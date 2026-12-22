<?php

declare(strict_types=1);

namespace Patrimeter\Security;

use Patrimeter\Domain\PasswordPolicy;
use Patrimeter\Security\Throttle\AuthThrottle;
use Patrimeter\Security\WebAuthn\WebAuthn;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Identity confirmation before a sensitive action (backup codes, authenticator app, sessions):
 * password entered again less than 5 minutes ago. A stolen session is therefore not enough to change
 * the authentication methods. A lost password can be replaced after a confirmation by passkey, which
 * serves for nothing else.
 */
final class Reauthentication
{
    public const int LIFETIME_SECONDS = 300;
    private const string SESSION_KEY = '_patrimeter_reauthenticated_at';
    private const string PASSKEY_SESSION_KEY = '_patrimeter_passkey_confirmed_at';

    public function __construct(
        private readonly PasswordHasherFactoryInterface $hashers,
        private readonly AuthThrottle $throttle,
        private readonly AuthJournal $journal,
        private readonly ClockInterface $clock,
        private readonly WebAuthn $webAuthn,
    ) {}

    public function isFresh(Request $request): bool
    {
        return $this->isRecent($request->getSession()->get(self::SESSION_KEY));
    }

    /** Identity confirmed by passkey less than 5 minutes ago: the next password change does not ask for the current one. */
    public function isFreshByPasskey(Request $request): bool
    {
        return $this->isRecent($request->getSession()->get(self::PASSKEY_SESSION_KEY));
    }

    /** The password is changed: the confirmation by passkey has served. */
    public function forgetPasskey(Request $request): void
    {
        $request->getSession()->remove(self::PASSKEY_SESSION_KEY);
    }

    /**
     * Checks one of the user's passkeys (answer to WebAuthn::confirmationOptions()), with the limiting of the codes.
     *
     * @return array{confirmed: bool, checked: bool, retryAfter: int} as confirm()
     */
    public function confirmByPasskey(Request $request, User $user, string $credential): array
    {
        $ip = PasswordLoginAuthenticator::clientIp($request);
        $wait = $this->throttle->codeRetryAfter($ip, $user->id);
        if ($wait > 0) {
            return ['confirmed' => false, 'checked' => false, 'retryAfter' => $wait];
        }
        if (!$this->webAuthn->confirms($request, $credential, $user->id)) {
            $this->throttle->recordCodeFailure($ip, $user->id);
            $this->journal->record($user->id, AuthJournal::REAUTH_FAILED, $request, false);

            return ['confirmed' => false, 'checked' => true, 'retryAfter' => $this->throttle->codeRetryAfter($ip, $user->id)];
        }
        $this->throttle->recordCodeSuccess($ip, $user->id);
        $request->getSession()->set(self::PASSKEY_SESSION_KEY, $this->now());
        $this->journal->record($user->id, AuthJournal::REAUTHENTICATED, $request);

        return ['confirmed' => true, 'checked' => true, 'retryAfter' => 0];
    }

    /**
     * Checks the password (with the same limiting as the sign-in).
     *
     * @return array{confirmed: bool, checked: bool, retryAfter: int} identity confirmed;
     *         password actually checked (otherwise immediate refusal during a delay);
     *         seconds to wait before a new attempt
     */
    public function confirm(Request $request, User $user, #[\SensitiveParameter] string $password): array
    {
        $ip = PasswordLoginAuthenticator::clientIp($request);
        $email = (string) $user->email;
        $wait = $this->throttle->passwordRetryAfter($ip, $email);
        if ($wait > 0) {
            return ['confirmed' => false, 'checked' => false, 'retryAfter' => $wait];
        }
        if (!$this->isValid($user, $password)) {
            $this->throttle->recordPasswordFailure($ip, $email);
            $this->journal->record($user->id, AuthJournal::REAUTH_FAILED, $request, false);

            return ['confirmed' => false, 'checked' => true, 'retryAfter' => $this->throttle->passwordRetryAfter($ip, $email)];
        }
        $this->throttle->recordPasswordSuccess($ip, $email);
        $request->getSession()->set(self::SESSION_KEY, $this->now());
        $this->journal->record($user->id, AuthJournal::REAUTHENTICATED, $request);

        return ['confirmed' => true, 'checked' => true, 'retryAfter' => 0];
    }

    /** Password of the account. */
    private function isValid(User $user, #[\SensitiveParameter] string $secret): bool
    {
        $hash = $user->getPassword();
        if ($hash === null || strlen($secret) > PasswordPolicy::MAX_BYTES) {
            return false;
        }

        return $this->hashers->getPasswordHasher(User::class)->verify($hash, $secret);
    }

    private function isRecent(mixed $timestamp): bool
    {
        return is_int($timestamp) && $this->now() - $timestamp <= self::LIFETIME_SECONDS;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
