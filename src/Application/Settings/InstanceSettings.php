<?php

declare(strict_types=1);

namespace Patrimeter\Application\Settings;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\EmailAddress;
use Patrimeter\Domain\Money;
use Patrimeter\Infrastructure\Persistence\InstanceSettingRepository;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\AuthSecrets;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Service\ResetInterface;

use function Symfony\Component\Translation\t;

/**
 * Settings of the instance that the administration can change (/admin/reglages). Two places, the interface always
 * winning: a value saved in the administration (encrypted in instance_settings), otherwise the environment
 * (.env.local, patrimeter.env, or the container's variables). Secrets and base settings (APP_SECRET, AUTH_SECRET_KEY,
 * DEFAULT_URI, TRUSTED_PROXIES…) and the addresses the server would fetch stay in the environment only.
 *
 * The services read them through %env(setting:NAME)% (SettingEnvVarProcessor), the mail transport and the critical
 * error email when sending: a change applies from the next request. Values are read once per request.
 */
final class InstanceSettings implements ResetInterface
{
    /**
     * Settings of the interface, by group, in the order of the page. Types: bool, text, secret, host, port,
     * encryption, email, optional_email, domains, origins, url, price, days, long_text. Labels in French (translation
     * keys).
     *
     * @var array<string, array{group: string, type: string, label: string}>
     */
    public const array DEFINITIONS = [
        'SMTP_ENABLED' => ['group' => 'mail', 'type' => 'bool', 'label' => 'Activer les envois d\'e-mails (SMTP)'],
        'SMTP_HOST' => ['group' => 'mail', 'type' => 'host', 'label' => 'Serveur d\'envoi (SMTP)'],
        'SMTP_PORT' => ['group' => 'mail', 'type' => 'port', 'label' => 'Port'],
        'SMTP_ENCRYPTION' => ['group' => 'mail', 'type' => 'encryption', 'label' => 'Chiffrement'],
        'SMTP_USER' => ['group' => 'mail', 'type' => 'text', 'label' => 'Utilisateur SMTP'],
        'SMTP_PASSWORD' => ['group' => 'mail', 'type' => 'secret', 'label' => 'Mot de passe SMTP'],
        'MAIL_FROM' => ['group' => 'mail', 'type' => 'mail_from', 'label' => 'Expéditeur des e-mails'],
        'ADMIN_EMAIL' => ['group' => 'mail', 'type' => 'optional_email', 'label' => 'Adresse des alertes du serveur'],
        'REGISTRATION_ENABLED' => ['group' => 'registration', 'type' => 'bool', 'label' => 'Inscription ouverte'],
        'REGISTRATION_ALLOWED_DOMAINS' => ['group' => 'registration', 'type' => 'domains', 'label' => 'Domaines autorisés à l\'inscription'],
        'DEMO_MODE' => ['group' => 'registration', 'type' => 'bool', 'label' => 'Mode démonstration'],
        'API_ENABLED' => ['group' => 'api', 'type' => 'bool', 'label' => 'API REST'],
        'MCP_ENABLED' => ['group' => 'api', 'type' => 'bool', 'label' => 'Serveur MCP'],
        'MCP_ALLOWED_ORIGINS' => ['group' => 'api', 'type' => 'origins', 'label' => 'Origines autorisées pour le MCP'],
        'GAMIFICATION' => ['group' => 'display', 'type' => 'bool', 'label' => 'Défis et étoiles'],
        'DOCUMENTATION_URL' => ['group' => 'display', 'type' => 'url', 'label' => 'Adresse de la documentation'],
        'DOCUMENTATION_ON_LOGIN' => ['group' => 'display', 'type' => 'bool', 'label' => 'Lien vers la documentation sur la page de connexion'],
        'SHOW_VERSION' => ['group' => 'display', 'type' => 'bool', 'label' => 'Version au pied des pages'],
        'ADMIN_SHORTCUT' => ['group' => 'display', 'type' => 'bool', 'label' => 'Raccourci vers l\'administration dans le menu Mon compte'],
        'SUBSCRIPTION_ENABLED' => ['group' => 'subscription', 'type' => 'bool', 'label' => 'Faire payer l\'accès à cette instance'],
        'STRIPE_SECRET_KEY' => ['group' => 'subscription', 'type' => 'secret', 'label' => 'Clé secrète de votre compte Stripe'],
        'STRIPE_MANAGED_PAYMENTS' => ['group' => 'subscription', 'type' => 'bool', 'label' => 'Encaissement par Stripe, en son nom (Managed Payments)'],
        'SUBSCRIPTION_PRICE_MONTH' => ['group' => 'subscription', 'type' => 'price', 'label' => 'Prix par mois, en euros'],
        'SUBSCRIPTION_PRICE_YEAR' => ['group' => 'subscription', 'type' => 'price', 'label' => 'Prix par an, en euros'],
        'SUBSCRIPTION_TRIAL_DAYS' => ['group' => 'subscription', 'type' => 'days', 'label' => 'Jours d\'essai gratuit'],
        'SUBSCRIPTION_TERMS' => ['group' => 'subscription', 'type' => 'long_text', 'label' => 'Texte de vos conditions de vente'],
        'SUBSCRIPTION_TERMS_EN' => ['group' => 'subscription', 'type' => 'long_text', 'label' => 'Le même texte, en anglais (facultatif)'],
        'SUBSCRIPTION_TERMS_URL' => ['group' => 'subscription', 'type' => 'url', 'label' => 'Adresse de vos conditions de vente'],
        'SUBSCRIPTION_KEY' => ['group' => 'subscription', 'type' => 'text', 'label' => 'Clé d\'activation du mode abonnement'],
    ];

    /** Group titles, in French (translation keys). */
    public const array GROUPS = [
        'registration' => 'Inscription et démonstration',
        'api' => 'API et MCP',
        'display' => 'Affichage',
        'subscription' => 'Abonnement',
        'mail' => 'Envoi des e-mails',
    ];

    private const string SMTP_BINDING = '_smtp_password_destination';
    private const array SMTP_DESTINATION = ['SMTP_HOST', 'SMTP_PORT', 'SMTP_ENCRYPTION', 'SMTP_USER'];

    private const int MAX_LENGTH = 500;
    private const int MAX_LONG_TEXT = 60_000;
    /** What the page of the status shows of a long text. */
    private const int EXCERPT = 60;
    /** Longest free trial Stripe accepts. */
    private const int MAX_TRIAL_DAYS = 730;

    /** @var array<string, string>|null values saved in the administration, by name (read once per request) */
    private ?array $overrides = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly InstanceSettingRepository $repository,
        private readonly AuthSecrets $secrets,
        private readonly ClockInterface $clock,
    ) {}

    /** Value saved in the administration, or null (then the environment applies). */
    public function override(string $name): ?string
    {
        return $this->overrides()[$name] ?? null;
    }

    /** Value in force: the administration's, otherwise the environment's (null if neither). */
    public function value(string $name): ?string
    {
        if (self::isMailField($name) && !$this->smtpEnabled()) {
            return '';
        }

        return $this->configuredValue($name);
    }

    public function configuredValue(string $name): ?string
    {
        if ($name === 'SMTP_PASSWORD' && !$this->passwordMatchesDestination($this->smtpDestination())) {
            return '';
        }

        return $this->override($name) ?? self::environment($name);
    }

    /** @param array<string, string> $changes */
    private function smtpDestination(#[\SensitiveParameter] array $changes = [], bool $environmentOnly = false): string
    {
        $parts = [];
        foreach (self::SMTP_DESTINATION as $name) {
            $parts[] = ($environmentOnly ? self::environment($name) : ($changes[$name] ?? $this->configuredValue($name))) ?? '';
        }

        return hash('sha256', serialize($parts));
    }

    private function passwordMatchesDestination(string $destination): bool
    {
        $binding = $this->override('SMTP_PASSWORD') === null ? $this->smtpDestination(environmentOnly: true) : $this->override(self::SMTP_BINDING);

        return $binding !== null && hash_equals($binding, $destination);
    }

    public static function isMailField(string $name): bool
    {
        return $name !== 'SMTP_ENABLED' && (self::DEFINITIONS[$name]['group'] ?? null) === 'mail';
    }

    /** Sending on unless SMTP_ENABLED says otherwise: absent, it is on; empty or "false", it is off. */
    public function smtpEnabled(): bool
    {
        return filter_var($this->override('SMTP_ENABLED') ?? self::environment('SMTP_ENABLED') ?? 'true', FILTER_VALIDATE_BOOL);
    }

    /**
     * Effective configuration shown to the administrator; never pass a secret value to the template.
     * @return array<string, array{value: string, masked: bool, modified: bool, editable: bool, group: string}>
     */
    public function overview(string $defaultUri): array
    {
        $rows = ['DEFAULT_URI' => ['value' => $defaultUri, 'masked' => false, 'modified' => false, 'editable' => false, 'group' => '']];
        foreach (self::DEFINITIONS as $name => $definition) {
            $override = $this->override($name);
            $value = $this->configuredValue($name) ?? '';
            $secret = $definition['type'] === 'secret';
            $rows[$name] = [
                'value' => match ($definition['type']) {
                    'secret' => '',
                    'bool' => ($name === 'SMTP_ENABLED' ? $this->smtpEnabled() : filter_var($value, FILTER_VALIDATE_BOOL)) ? 'true' : 'false',
                    'long_text' => mb_strimwidth(strtr($value, "\n", ' '), 0, self::EXCERPT, '…'),
                    default => $value,
                },
                'masked' => $secret && $value !== '',
                'modified' => $override !== null,
                'editable' => !self::isMailField($name) || $this->smtpEnabled(),
                'group' => $definition['group'],
            ];
        }

        return $rows;
    }

    /** Value of the environment alone (.env files loaded by Symfony, or the real variables). */
    public static function environment(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_scalar($value) && $value !== false ? (string) $value : null;
    }

    /**
     * Saves a value typed in the administration (normalized), or tells why it is refused.
     *
     * @return \Symfony\Contracts\Translation\TranslatableInterface|null the error, null when saved
     */
    public function save(string $name, string $typed): ?\Symfony\Contracts\Translation\TranslatableInterface
    {
        $definition = self::DEFINITIONS[$name] ?? throw new \InvalidArgumentException("Réglage inconnu : $name");
        $value = self::normalize($definition['type'], $typed);
        if ($value === null) {
            return self::error($definition['type']);
        }
        $this->connection->transactional(function () use ($name, $value): void {
            $this->store($name, $value);
            if ($name === 'SMTP_PASSWORD') {
                $this->store(self::SMTP_BINDING, $this->smtpDestination());
            }
        });
        $this->overrides = null;

        return null;
    }

    /**
     * @param array<array-key, mixed> $typed
     * @return array{changed: bool, errors: list<\Symfony\Contracts\Translation\TranslatableInterface>}
     */
    public function saveGroup(string $group, #[\SensitiveParameter] array $typed, AdminJournal $journal): array
    {
        $changes = [];
        $errors = [];
        $smtpInput = isset($typed['SMTP_ENABLED']) && is_string($typed['SMTP_ENABLED']) ? $typed['SMTP_ENABLED'] : null;
        $disableMail = $group === 'mail' && (is_string($smtpInput)
            ? self::normalize('bool', $smtpInput) === 'false'
            : !$this->smtpEnabled());
        foreach (self::DEFINITIONS as $name => $definition) {
            $type = $definition['type'];
            if ($disableMail && self::isMailField($name)) {
                continue;
            }
            if (($name === 'SMTP_ENABLED' && !array_key_exists($name, $typed)) || $definition['group'] !== $group || (!array_key_exists($name, $typed) && $type !== 'bool')) {
                continue;
            }
            $input = array_key_exists($name, $typed) ? (is_string($typed[$name]) ? $typed[$name] : null) : '0';
            if ($type === 'secret' && $input === '') {
                continue;
            }
            $value = $input !== null ? self::normalize($type, $input) : null;
            if ($value === null) {
                $errors[] = t('%setting% : %error%', ['%setting%' => t($definition['label']), '%error%' => self::error($type)]);
                continue;
            }
            $current = $this->override($name) ?? self::environment($name);
            // A field left empty where nothing was set is no change.
            if ($name === 'SMTP_PASSWORD' || $value !== ($current === null ? '' : self::normalize($type, $current))) {
                $changes[$name] = $value;
            }
        }
        $destination = $this->smtpDestination($changes);
        if ($group === 'mail' && !$disableMail && !isset($changes['SMTP_PASSWORD']) && !$this->passwordMatchesDestination($destination)
            && ($changes['SMTP_USER'] ?? $this->configuredValue('SMTP_USER') ?? '') !== '') {
            $errors[] = t('Saisissez le mot de passe du relais SMTP ou effacez son utilisateur pour envoyer sans authentification.');
        }
        if ($errors !== [] || $changes === []) {
            return ['changed' => false, 'errors' => $errors];
        }
        $this->connection->transactional(function () use ($changes, $journal, $destination): void {
            if (isset($changes['SMTP_PASSWORD'])) {
                $this->store(self::SMTP_BINDING, $destination);
            }
            foreach ($changes as $name => $value) {
                $this->store($name, $value);
                $journal->record(AdminJournal::SETTING_CHANGED, $name);
            }
        });
        $this->overrides = null;

        return ['changed' => true, 'errors' => []];
    }

    private function store(string $name, #[\SensitiveParameter] string $value): void
    {
        $this->repository->save($name, $this->secrets->encryptInstanceValue(self::context($name), $value), $this->clock->now()->getTimestamp());
    }

    /** Back to the environment's value. */
    public function restore(string $name): void
    {
        $this->connection->transactional(function () use ($name): void {
            $this->repository->delete($name);
            if ($name === 'SMTP_PASSWORD') {
                $this->repository->delete(self::SMTP_BINDING);
            }
        });
        $this->overrides = null;
    }

    /** Every value back to the environment's, but those of the group left out. */
    public function restoreAll(AdminJournal $journal, string $except): void
    {
        $this->connection->transactional(function () use ($journal, $except): void {
            foreach (array_keys($this->repository->all()) as $name) {
                if ((self::DEFINITIONS[$name]['group'] ?? null) === $except) {
                    continue;
                }
                $this->repository->delete($name);
                if ($name !== self::SMTP_BINDING) {
                    $journal->record(AdminJournal::SETTING_RESET, $name);
                }
            }
        });
        $this->overrides = null;
    }

    /** Values encrypted again with the current AUTH_SECRET_KEY (rotation); number of settings. */
    public function reencryptAll(): int
    {
        $count = 0;
        foreach ($this->repository->all() as $name => $stored) {
            // Changed or removed since it was read (administration at the same time): the newer value stays.
            if ($this->repository->replace($name, $stored, $this->secrets->reencryptInstanceValue(self::context($name), $stored))) {
                ++$count;
            }
        }
        $this->overrides = null;

        return $count;
    }

    /** Normalized value, or null if the typed text does not fit the type. Empty is allowed where the setting can be. */
    public static function normalize(string $type, string $typed): ?string
    {
        if ($type === 'long_text') {
            $text = trim(str_replace(["\r\n", "\r"], "\n", $typed));

            return mb_strlen($text) > self::MAX_LONG_TEXT || preg_match('/[^\P{Cc}\n\t]/u', $text) !== 0 ? null : $text;
        }
        $value = trim($typed);
        if (mb_strlen($value) > self::MAX_LENGTH || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return null;
        }

        return match ($type) {
            'bool' => in_array($value, ['1', 'true'], true) ? 'true' : (in_array($value, ['', '0', 'false'], true) ? 'false' : null),
            'text', 'secret' => $value,
            'host' => $value === '' || preg_match('/\A[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?\z|\A\[?[0-9A-Fa-f:.]+\]?\z/', $value) === 1 ? $value : null,
            'port' => $value === '' || (ctype_digit($value) && (int) $value >= 1 && (int) $value <= 65535) ? $value : null,
            'encryption' => in_array(strtolower($value), ['starttls', 'tls', 'none'], true) ? strtolower($value) : null,
            'optional_email' => $value === '' ? '' : EmailAddress::normalize($value),
            'mail_from' => self::sender($value),
            'domains' => self::list($value, '/\A(?=.{1,253}\z)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+\z/'),
            'origins' => self::list($value, '#\Ahttps?://[a-z0-9.-]+(:\d{1,5})?\z#'),
            'price' => self::isPrice($value) ? $value : null,
            'days' => $value === '' || (ctype_digit($value) && (int) $value <= self::MAX_TRIAL_DAYS) ? $value : null,
            'url' => $value === '' || (filter_var($value, FILTER_VALIDATE_URL) !== false && str_starts_with(strtolower($value), 'https://')) ? $value : null,
            default => null,
        };
    }

    /** Empty (not on sale), or an amount from 1 to 10,000 euros. */
    private static function isPrice(string $value): bool
    {
        try {
            $cents = $value === '' ? 100 : Money::parse($value);
        } catch (\InvalidArgumentException) {
            return false;
        }

        return $cents >= 100 && $cents <= 1_000_000;
    }

    /** Values saved in the administration are read again at the next request (long-running processes). */
    #[\Override]
    public function reset(): void
    {
        $this->overrides = null;
    }

    /** @return array<string, string> */
    private function overrides(): array
    {
        if ($this->overrides === null) {
            $this->overrides = [];
            try {
                $stored = $this->repository->all();
            } catch (\Doctrine\DBAL\Exception) {
                // Database not migrated yet (installation, update): the environment alone.
                return [];
            }
            foreach ($stored as $name => $encrypted) {
                if (isset(self::DEFINITIONS[$name]) || $name === self::SMTP_BINDING) {
                    try {
                        $this->overrides[$name] = $this->secrets->decryptInstanceValue(self::context($name), $encrypted);
                    } catch (\UnexpectedValueException) {
                        // Unreadable (AUTH_SECRET_KEY changed without rotation): the environment applies.
                    }
                }
            }
        }

        return $this->overrides;
    }

    /**
     * Comma- or space-separated list, lower case, each item matching $pattern; null if one does not.
     *
     * @param non-empty-string $pattern
     */
    private static function list(string $value, string $pattern): ?string
    {
        $items = preg_split('/[\s,]+/', strtolower($value), -1, PREG_SPLIT_NO_EMPTY);
        if ($items === false) {
            return null;
        }
        foreach ($items as $item) {
            if (preg_match($pattern, $item) !== 1) {
                return null;
            }
        }

        return implode(',', $items);
    }

    private static function error(string $type): \Symfony\Contracts\Translation\TranslatableInterface
    {
        return match ($type) {
            'host' => t('Nom de serveur invalide.'),
            'port' => t('Port invalide : un nombre de 1 à 65535, ou vide.'),
            'encryption' => t('Chiffrement attendu : starttls, tls ou none.'),
            'optional_email' => t('Adresse e-mail invalide.'),
            'mail_from' => t('Expéditeur invalide : une adresse e-mail, avec ou sans nom (Patrimeter <patrimeter@exemple.fr>).'),
            'domains' => t('Domaines invalides : par exemple exemple.fr, autre.org'),
            'origins' => t('Origines invalides : par exemple https://claude.ai'),
            'url' => t('Adresse invalide : une adresse https://, ou vide.'),
            'price' => t('Prix invalide : par exemple 3 ou 2,50, ou vide.'),
            'days' => t('Nombre de jours invalide : de 0 à 730, ou vide.'),
            'long_text' => t('Texte invalide : 60 000 caractères au plus, sans mise en forme.'),
            default => t('Valeur invalide.'),
        };
    }

    /** Sender of the emails, "Name <address>" or an address alone, as Symfony Mime reads it; null if it cannot. */
    private static function sender(string $value): ?string
    {
        try {
            $address = Address::create($value);
        } catch (\Symfony\Component\Mime\Exception\InvalidArgumentException|\Symfony\Component\Mime\Exception\RfcComplianceException) {
            return null;
        }

        return EmailAddress::normalize($address->getAddress()) === null ? null : $value;
    }

    private static function context(string $name): string
    {
        return 'instance_settings.value:' . $name;
    }
}
