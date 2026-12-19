<?php

declare(strict_types=1);

namespace Patrimeter\Security\Admin;

use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Patrimeter\Infrastructure\Persistence\AdminRepository;
use Patrimeter\Security\AuthSecrets;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The single admin account of the instance and its setup code.
 *
 * - The setup code (app:admin:setup-code, and at each start of the container while there is no admin) opens the
 *   wizard: 16 characters of an alphabet without look-alikes (80 bits), valid 24 hours, only its hash is kept.
 * - The wizard saves an account waiting for its TOTP; the first valid code makes it usable and spends the setup code.
 * - Signing in asks the password and a TOTP code together; a code (its time step) is never accepted twice.
 */
final class AdminAccounts
{
    public const int SETUP_CODE_LIFETIME = 86_400;
    public const int LOGIN_MAX_LENGTH = 40;
    private const string CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const int CODE_LENGTH = 16;
    private const int SECRET_BYTES = 20;
    private const int PERIOD = 30;
    private const int DIGITS = 6;
    private const string ISSUER = 'Patrimeter (administration)';

    public function __construct(
        private readonly AdminRepository $admins,
        private readonly AuthSecrets $secrets,
        private readonly PasswordHasherFactoryInterface $hashers,
        private readonly ClockInterface $clock,
    ) {}

    /** True once the wizard is over: an admin with a confirmed TOTP exists. */
    public function exists(): bool
    {
        return ($this->admins->account()['totp_confirmed_at'] ?? null) !== null;
    }

    /** New setup code, replacing the previous one; null if an admin already exists (nothing to set up). */
    public function issueSetupCode(): ?string
    {
        if ($this->exists()) {
            return null;
        }
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; ++$i) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }
        $this->admins->storeSetupCode(self::codeHash($code), $this->now() + self::SETUP_CODE_LIFETIME);

        return implode('-', str_split($code, 4));
    }

    /** The code typed matches the one printed and has not expired (spaces, dashes and case ignored). */
    public function isSetupCodeValid(#[\SensitiveParameter] string $typed): bool
    {
        $stored = $this->admins->setupCode();
        $normalized = self::normalizeCode($typed);

        // Not a MAC, whatever Psalm infers from the prefix written in codeHash(): the prefix only keeps this hash apart
        // from other uses, and the secret is the code itself (16 random characters out of 32, i.e. 80 bits, short-lived
        // and used once), hence the finding left aside.
        /** @psalm-suppress TaintedHardcodedSecret */
        return $stored !== null && $stored['expires_at'] > $this->now() && strlen($normalized) === self::CODE_LENGTH
            && hash_equals($stored['code_hash'], self::codeHash($normalized));
    }

    /**
     * Account saved waiting for its TOTP (in place of an unfinished one), bound to the setup code typed (already checked
     * by isSetupCodeValid); its identifier, or null if an admin exists.
     */
    public function startSetup(string $login, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $setupCode): ?string
    {
        $uuid = Uuid::v7()->toRfc4122();
        $secret = Base32::encodeUpperUnpadded(random_bytes(self::SECRET_BYTES));
        $hash = $this->hashers->getPasswordHasher(AdminUser::class)->hash($password);
        $saved = $this->admins->savePending($uuid, $login, $hash, $this->secrets->encryptInstanceValue(self::totpContext($uuid), $secret), bin2hex(random_bytes(16)), self::codeHash(self::normalizeCode($setupCode)), $this->now());

        return $saved ? $uuid : null;
    }

    /** TOTP secret of the account waiting for its first code, or null (no such account, or already confirmed). */
    public function pendingSecret(string $uuid): ?string
    {
        $account = $this->admins->account();
        if ($account === null || $account['totp_confirmed_at'] !== null || !hash_equals($account['uuid'], $uuid)) {
            return null;
        }

        return $this->secrets->decryptInstanceValue(self::totpContext($uuid), $account['totp_secret']);
    }

    public function login(): ?string
    {
        return $this->admins->account()['login'] ?? null;
    }

    /** otpauth:// address of the QR code. */
    public function provisioningUri(string $login, #[\SensitiveParameter] string $secret): string
    {
        $totp = $this->totp($secret);
        $totp->setLabel($login !== '' ? $login : 'admin');
        $totp->setIssuer(self::ISSUER);

        return $totp->getProvisioningUri();
    }

    /** The setup code that allowed this pending account is still in force (not replaced by a newer one, not expired). */
    public function isPendingSetupCurrent(string $uuid): bool
    {
        return $this->admins->isPendingCodeCurrent($uuid, $this->now());
    }

    /** First code of the wizard: the account becomes usable; false if the code is wrong or the setup code no longer valid. */
    public function confirmSetup(string $uuid, #[\SensitiveParameter] string $code): bool
    {
        $secret = $this->pendingSecret($uuid);
        $step = $secret === null ? null : $this->matchingStep($secret, $code);

        return $step !== null && $this->admins->confirm($uuid, $step, $this->now());
    }

    /** Code typed at sign-in: valid for this admin and never used before (the step is spent). */
    public function verifyLoginCode(AdminUser $admin, #[\SensitiveParameter] string $code): bool
    {
        $account = $this->admins->account();
        if ($account === null || !hash_equals($account['uuid'], $admin->uuid)) {
            return false;
        }
        try {
            $secret = $this->secrets->decryptInstanceValue(self::totpContext($admin->uuid), $account['totp_secret']);
        } catch (\UnexpectedValueException) {
            return false;
        }
        $step = $this->matchingStep($secret, $code);

        return $step !== null && $this->admins->useTotpStep($admin->uuid, $step, $this->now());
    }

    /** Deletes the admin account (app:admin:reset); the wizard comes back. */
    public function reset(): void
    {
        $this->admins->delete();
    }

    /** TOTP secret encrypted again with the current AUTH_SECRET_KEY (rotation); false without an admin. */
    public function reencryptTotpSecret(): bool
    {
        $account = $this->admins->account();
        if ($account === null) {
            return false;
        }
        $context = self::totpContext($account['uuid']);
        $this->admins->replaceTotpSecret($account['uuid'], $account['totp_secret'], $this->secrets->reencryptInstanceValue($context, $account['totp_secret']));

        return true;
    }

    /** Time step whose code is the one typed (current step, or the previous one for a code typed at the last second). */
    private function matchingStep(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): ?int
    {
        $code = (string) preg_replace('/\s+/', '', $code);
        if (preg_match('/\A\d{' . self::DIGITS . '}\z/', $code) !== 1) {
            return null;
        }
        $totp = $this->totp($secret);
        $current = intdiv($this->now(), self::PERIOD);
        foreach ([$current, $current - 1] as $step) {
            if (hash_equals($totp->at(max(0, $step * self::PERIOD)), $code)) {
                return $step;
            }
        }

        return null;
    }

    private function totp(#[\SensitiveParameter] string $secret): TOTP
    {
        if ($secret === '') {
            throw new \LogicException('Secret TOTP vide.');
        }

        return TOTP::create($secret, self::PERIOD, 'sha1', self::DIGITS, clock: $this->clock);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private static function normalizeCode(#[\SensitiveParameter] string $typed): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $typed));
    }

    private static function codeHash(string $normalizedCode): string
    {
        return hash('sha256', 'admin-setup:' . $normalizedCode);
    }

    private static function totpContext(string $uuid): string
    {
        return 'admin_account.totp_secret:' . $uuid;
    }
}
