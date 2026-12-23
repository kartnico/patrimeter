<?php

declare(strict_types=1);

namespace Patrimeter\Application\Admin;

use Patrimeter\Application\Calendar;
use Patrimeter\Application\PasswordReset;
use Patrimeter\Domain\EmailAddress;
use Patrimeter\Domain\UserId;
use Patrimeter\Http\PublicUrl;
use Patrimeter\Infrastructure\Mail\AccountMailer;
use Patrimeter\Infrastructure\Persistence\BackupCodeRepository;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\AuthJournal;
use Patrimeter\Security\OneTimeTokens;
use Patrimeter\Security\UserSessions;
use Patrimeter\Subscription\StripeFailure;
use Patrimeter\Subscription\Subscriptions;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Translation\t;

/**
 * Users managed by the administrator (/admin/utilisateurs), with the same services as the console commands. The admin
 * sees the metadata of the accounts only, never a portfolio; each action is written to the admin journal and, when the
 * account has an address and SMTP is set, told to the user by email.
 *
 * - Creation (an email address or a login): the account has no password yet; the activation link (7 days, single use)
 *   lets the user choose one, then set up the authenticator app at the first sign-in, as any new account.
 * - Lost password: a link to choose a new one (PasswordReset), for a server without SMTP or an account without address;
 *   it asks for the recovery key, which keeps the data, so that the link alone never opens them, not even for the admin.
 * - Suspension: no more sign-in nor API token until reactivated; the open sessions end.
 * - TOTP reset: the app and the backup codes removed, the sessions ended; a new app is asked at the next sign-in.
 * - Deletion: immediate, the account and all its data, as when users delete their own account.
 *
 * @phpstan-type UserLine array{id: string, email: ?string, created_at: string, email_verified_at: ?string, totp_enabled_at: ?string, suspended_at: ?string, has_password: bool, passkeys: int, demo: bool, accounts: int, last_sign_in: ?string}
 */
final class UserAdministration
{
    public const string ACTIVATION = 'activation';
    public const int ACTIVATION_LIFETIME = 7 * 86_400;

    public function __construct(
        private readonly UserRepository $users,
        private readonly OneTimeTokens $tokens,
        private readonly PasswordReset $passwordReset,
        private readonly PublicUrl $publicUrl,
        private readonly AccountMailer $mailer,
        private readonly UserSessions $sessions,
        private readonly BackupCodeRepository $backupCodes,
        private readonly AdminJournal $journal,
        private readonly Calendar $calendar,
        private readonly LoggerInterface $logger,
        private readonly Subscriptions $subscriptions,
    ) {}

    /** @return list<UserLine> every account, demonstration ones included */
    public function all(): array
    {
        return $this->users->summaries([AuthJournal::LOGIN, AuthJournal::LOGIN_TRUSTED_BROWSER]);
    }

    /** Identifier typed by the admin: an email address, or a login for an account without email; null if neither. */
    public static function identifier(string $typed): ?string
    {
        return EmailAddress::normalizeIdentifier(mb_substr(trim($typed), 0, EmailAddress::MAX_LENGTH));
    }

    /** New account without password; its activation link, or null if the identifier is already taken. */
    public function create(string $identifier): ?string
    {
        if ($this->users->findByEmail($identifier) !== null) {
            return null;
        }
        $id = UserId::fromString(Uuid::v7()->toRfc4122());
        $now = $this->calendar->timestamp();
        // Address vouched for by the administrator, as with app:user:create.
        $this->users->create($id, $identifier, null, $now, $now);
        $this->journal->record(AdminJournal::USER_CREATED, $identifier);

        return $this->sendActivation($id, $identifier);
    }

    /** New activation link for an account still without password (the previous links are revoked); null otherwise. */
    public function renewActivation(UserId $id): ?string
    {
        $user = $this->users->find($id);
        if ($user === null || $user['password_hash'] !== null || $user['email'] === null) {
            return null;
        }
        $this->tokens->revokeAll($id, self::ACTIVATION);
        $this->journal->record(AdminJournal::USER_ACTIVATION_LINK, $user['email']);

        return $this->sendActivation($id, $user['email']);
    }

    /** Link to choose a new password, to hand over to the user; null for an account that never had one, or a demo. */
    public function passwordLink(UserId $id): ?string
    {
        $identifier = $this->identifierOf($id);
        if ($identifier === null || ($this->users->find($id)['password_hash'] ?? null) === null) {
            return null;
        }
        $this->journal->record(AdminJournal::USER_PASSWORD_LINK, $identifier);
        $this->notify($identifier, t('Patrimeter : lien de nouveau mot de passe'), t('L\'administrateur du serveur a créé un lien pour choisir un nouveau mot de passe. Il vous le transmet lui-même : si vous n\'avez rien demandé, prévenez-le.'));

        return $this->passwordReset->linkToHandOver($id);
    }

    public function suspend(UserId $id): bool
    {
        $identifier = $this->identifierOf($id);
        if ($identifier === null) {
            return false;
        }
        // Already suspended (a form sent twice): the date of the suspension stays, nothing to record nor to tell.
        if ($this->users->isSuspended($id)) {
            return true;
        }
        $this->users->setSuspended($id, $this->calendar->timestamp());
        $this->sessions->revokeOthers(null, $id);
        $this->journal->record(AdminJournal::USER_SUSPENDED, $identifier);
        $this->notify($identifier, t('Patrimeter : compte suspendu'), t('L\'administrateur du serveur a suspendu votre compte : vous ne pourrez plus vous connecter tant qu\'il ne l\'aura pas réactivé. Vos données sont conservées.'));

        return true;
    }

    public function reactivate(UserId $id): bool
    {
        $identifier = $this->identifierOf($id);
        if ($identifier === null) {
            return false;
        }
        // Not suspended: no "account reactivated" email to someone who was never told of a suspension.
        if (!$this->users->isSuspended($id)) {
            return true;
        }
        $this->users->setSuspended($id, null);
        $this->journal->record(AdminJournal::USER_REACTIVATED, $identifier);
        $this->notify($identifier, t('Patrimeter : compte réactivé'), t('L\'administrateur du serveur a réactivé votre compte : vous pouvez de nouveau vous y connecter.'));

        return true;
    }

    public function resetTotp(UserId $id): bool
    {
        $identifier = $this->identifierOf($id);
        if ($identifier === null) {
            return false;
        }
        $this->users->disableTotp($id);
        $this->backupCodes->replaceAll($id, [], $this->calendar->timestamp());
        $this->sessions->revokeOthers(null, $id);
        $this->journal->record(AdminJournal::USER_TOTP_RESET, $identifier);
        $this->notify($identifier, t('Patrimeter : application d\'authentification réinitialisée'), t('L\'administrateur du serveur a retiré votre application d\'authentification et vos codes de secours. Vous en configurerez une nouvelle à votre prochaine connexion.'));

        return true;
    }

    /** On an instance that charges for its access: free access for this user, or no more; false if they pay for it. */
    public function offerAccess(UserId $id, bool $offered): bool
    {
        $identifier = $this->identifierOf($id);
        if ($identifier === null || !$this->subscriptions->offer($id, $offered)) {
            return false;
        }
        $this->journal->record($offered ? AdminJournal::USER_ACCESS_OFFERED : AdminJournal::USER_ACCESS_WITHDRAWN, $identifier);

        return true;
    }

    /**
     * Deletes the account and all its data at once; false if it does not exist, or if Stripe could not be told to stop
     * its subscription.
     */
    public function delete(UserId $id): bool
    {
        $identifier = $this->identifierOf($id);
        if ($identifier === null) {
            return false;
        }
        try {
            $this->subscriptions->stop($id);
        } catch (StripeFailure $failure) {
            $this->logger->error('Stripe: {reason}', ['reason' => $failure->getMessage()]);

            return false;
        }
        $locale = $this->users->emailLocale($id);
        $this->users->delete($id);
        $this->logger->notice('Account deleted by the administrator.', ['user' => $id->value]);
        $this->journal->record(AdminJournal::USER_DELETED, $identifier);
        $this->notify($identifier, t('Patrimeter : compte supprimé'), t('L\'administrateur du serveur a supprimé votre compte et toutes ses données.'), $locale);

        return true;
    }

    private function sendActivation(UserId $id, string $identifier): string
    {
        $link = $this->publicUrl->generate('app_activation', ['token' => $this->tokens->issue($id, self::ACTIVATION, self::ACTIVATION_LIFETIME)]);
        $this->mailer->send($identifier, t('Patrimeter : activez votre compte'), 'activation', ['link' => $link]);

        return $link;
    }

    private function identifierOf(UserId $id): ?string
    {
        $user = $this->users->find($id);

        return $user === null || $user['demo_expires_at'] !== null ? null : ($user['email'] ?? $id->value);
    }

    private function notify(string $identifier, \Symfony\Contracts\Translation\TranslatableInterface $subject, \Symfony\Contracts\Translation\TranslatableInterface $event, ?string $locale = null): void
    {
        $this->mailer->send($identifier, $subject, 'security_notice', ['event' => $event, 'by_admin' => true], $locale);
    }
}
