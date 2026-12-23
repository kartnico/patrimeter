<?php

declare(strict_types=1);

namespace Patrimeter\Security\Admin;

use Patrimeter\Infrastructure\Persistence\AdminRepository;
use Patrimeter\Security\AuthSecrets;
use Patrimeter\Security\PasswordLoginAuthenticator;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Journal of the administrator's actions (/admin/journal): what was done, when, from which address (IP), and on whom (the identifier of a
 * user, a setting's name), the target encrypted by AuthSecrets and bound to its line.
 */
final class AdminJournal
{
    public const string SETUP = 'setup';
    public const string SIGN_IN = 'sign_in';
    public const string USER_CREATED = 'user_created';
    public const string USER_DELETED = 'user_deleted';
    public const string USER_SUSPENDED = 'user_suspended';
    public const string USER_REACTIVATED = 'user_reactivated';
    public const string USER_TOTP_RESET = 'user_totp_reset';
    public const string USER_ACTIVATION_LINK = 'user_activation_link';
    public const string USER_PASSWORD_LINK = 'user_password_link';
    public const string SETTING_CHANGED = 'setting_changed';
    public const string SETTING_RESET = 'setting_reset';
    public const string TEST_EMAIL = 'test_email';
    public const string ACTIONS_UNLOCKED = 'actions_unlocked';
    public const string USER_ACCESS_OFFERED = 'user_access_offered';
    public const string USER_ACCESS_WITHDRAWN = 'user_access_withdrawn';
    public const string STRIPE_TESTED = 'stripe_tested';

    /** Label of each action, in French (translation keys). */
    public const array LABELS = [
        self::SETUP => 'Compte d\'administration créé',
        self::SIGN_IN => 'Connexion',
        self::USER_CREATED => 'Utilisateur créé',
        self::USER_DELETED => 'Utilisateur supprimé',
        self::USER_SUSPENDED => 'Utilisateur suspendu',
        self::USER_REACTIVATED => 'Utilisateur réactivé',
        self::USER_TOTP_RESET => 'Application d\'authentification réinitialisée',
        self::USER_ACTIVATION_LINK => 'Nouveau lien d\'activation',
        self::USER_PASSWORD_LINK => 'Lien de nouveau mot de passe',
        self::SETTING_CHANGED => 'Réglage modifié',
        self::SETTING_RESET => 'Réglage rendu à l\'environnement',
        self::TEST_EMAIL => 'E-mail de test envoyé',
        self::ACTIONS_UNLOCKED => 'Actions sur les utilisateurs déverrouillées',
        self::USER_ACCESS_OFFERED => 'Accès offert à un utilisateur',
        self::USER_ACCESS_WITHDRAWN => 'Accès offert retiré',
        self::STRIPE_TESTED => 'Connexion à Stripe vérifiée',
    ];

    public const int SHOWN = 200;

    public function __construct(
        private readonly AdminRepository $admins,
        private readonly AuthSecrets $secrets,
        private readonly ClockInterface $clock,
        private readonly RequestStack $requests,
    ) {}

    public function record(string $action, ?string $target = null): void
    {
        $request = $this->requests->getMainRequest();
        $id = $this->admins->addJournalLine($action, $request === null ? null : PasswordLoginAuthenticator::clientIp($request), $this->clock->now()->getTimestamp());
        if ($target !== null) {
            $this->admins->setJournalTarget($id, $this->secrets->encryptInstanceValue(self::context($id), $target));
        }
    }

    /** @return list<array{label: string, target: ?string, ip: ?string, at: string}> latest first, at: UTC timestamp (YYYY-MM-DDTHH:MM:SSZ) */
    public function latest(): array
    {
        $lines = [];
        foreach ($this->admins->journal(self::SHOWN) as $line) {
            try {
                $target = $line['target'] === null ? null : $this->secrets->decryptInstanceValue(self::context($line['id']), $line['target']);
            } catch (\UnexpectedValueException) {
                $target = '?';
            }
            $lines[] = [
                'label' => self::LABELS[$line['action']] ?? $line['action'],
                'target' => $target,
                'ip' => $line['ip'],
                'at' => gmdate('Y-m-d\TH:i:s\Z', $line['created_at']),
            ];
        }

        return $lines;
    }

    /** Targets encrypted again with the current AUTH_SECRET_KEY (rotation); number of lines. */
    public function reencryptAll(): int
    {
        $count = 0;
        foreach ($this->admins->journalTargets() as $id => $stored) {
            $this->admins->replaceJournalTarget($id, $stored, $this->secrets->reencryptInstanceValue(self::context($id), $stored));
            ++$count;
        }

        return $count;
    }

    private static function context(int $id): string
    {
        return 'admin_journal.target:' . $id;
    }
}
