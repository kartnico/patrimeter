<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * What the installation wizard checks in the configuration (.env.local, or patrimeter.env in a container), seen from
 * the request that displays it: each point is either right, or says what to change. Nothing blocks the creation of
 * the first account; the administrator decides.
 */
final class InstallationChecks
{
    public function __construct(
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $defaultUri,
        #[Autowire('%env(setting:SMTP_HOST)%')]
        private readonly string $smtpHost,
        #[Autowire('%env(setting:ADMIN_EMAIL)%')]
        private readonly string $adminEmail,
    ) {}

    /** @return list<array{label: TranslatableInterface, ok: bool, detail: TranslatableInterface, value: string, setting: ?string}> value: what is configured */
    public function of(Request $request): array
    {
        $here = $request->getSchemeAndHttpHost();
        $address = rtrim($this->defaultUri, '/');
        $smtp = trim($this->smtpHost);
        $alerts = trim($this->adminEmail);

        return [
            self::https($request),
            self::check(
                $address,
                t('Adresse du site (DEFAULT_URI)'),
                $address === $here,
                t('Les liens des e-mails mènent à %address%.', ['%address%' => $address]),
                t('Les liens des e-mails mèneront à %address% et non à %here% : corrigez DEFAULT_URI.', ['%address%' => $address, '%here%' => $here]),
            ),
            self::check(
                $smtp,
                t('Envoi des e-mails (SMTP_HOST)'),
                $smtp !== '',
                t('Réinitialisation du mot de passe, rappels et alertes partent par %host%.', ['%host%' => $smtp]),
                t('Aucun serveur d\'envoi : ni réinitialisation du mot de passe par e-mail, ni rappel mensuel, ni alerte.'),
                'SMTP_HOST',
            ),
            self::check(
                $alerts,
                t('Alertes de l\'administrateur (ADMIN_EMAIL)'),
                $alerts !== '' && !str_ends_with($alerts, '@localhost'),
                t('Les alertes du serveur partent vers %email%.', ['%email%' => $alerts]),
                t('Indiquez votre adresse dans ADMIN_EMAIL pour recevoir les alertes du serveur (service en panne, nouvelle version).'),
                'ADMIN_EMAIL',
            ),
        ];
    }

    /** @return array{label: TranslatableInterface, ok: bool, detail: TranslatableInterface, value: string, setting: ?string} */
    public static function https(Request $request): array
    {
        return self::check(
            $request->getScheme(),
            t('Connexion chiffrée (HTTPS)'),
            $request->isSecure(),
            t('Les mots de passe et les données circulent chiffrés.'),
            t('Cette page est servie sans HTTPS : configurez un certificat ou un proxy inverse avant d\'y saisir vos données.'),
        );
    }

    /** @return array{label: TranslatableInterface, ok: bool, detail: TranslatableInterface, value: string, setting: ?string} */
    private static function check(string $value, TranslatableInterface $label, bool $ok, TranslatableInterface $right, TranslatableInterface $fix, ?string $setting = null): array
    {
        return ['label' => $label, 'ok' => $ok, 'detail' => $ok ? $right : $fix, 'value' => $value, 'setting' => $setting];
    }
}
