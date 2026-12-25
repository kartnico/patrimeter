<?php

declare(strict_types=1);

namespace Patrimeter\Controller\Admin;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Domain\EmailAddress;
use Patrimeter\Infrastructure\Mail\AccountMailer;
use Patrimeter\Infrastructure\Mail\MailDelivery;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Subscription\SubscriptionMode;
use Patrimeter\Subscription\Subscriptions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Settings of the instance (InstanceSettings): one form per group; a value saved here overrides the environment from
 * the next request, and can go back to the environment's. The SMTP password is never shown: left empty, it is kept.
 */
final class AdminSettingsController extends AbstractController
{
    public function __construct(
        private readonly InstanceSettings $settings,
        private readonly AdminJournal $journal,
        private readonly SubscriptionMode $subscriptionMode,
        private readonly Subscriptions $subscriptions,
    ) {}

    #[Route('/admin/reglages', name: 'app_admin_settings', methods: ['GET'])]
    public function index(
        MailDelivery $delivery,
        #[Autowire('%env(default::PATRIMETER_INSTALL)%')]
        ?string $install = null,
    ): Response {
        $groups = [];
        foreach (InstanceSettings::GROUPS as $group => $title) {
            $groups[$group] = ['title' => $title, 'settings' => []];
        }
        $mailConfigured = $delivery->isConfigured();
        foreach (InstanceSettings::DEFINITIONS as $name => $definition) {
            $value = $this->settings->configuredValue($name);
            $environment = InstanceSettings::environment($name);
            $groups[$definition['group']]['settings'][] = [
                'name' => $name,
                'label' => $definition['label'],
                'type' => $definition['type'],
                'value' => $definition['type'] === 'secret' ? '' : (string) $value,
                'is_set' => $value !== null && $value !== '',
                // The switch of SMTP_ENABLED shows the state in force, on when the variable is absent.
                'checked' => $name === 'SMTP_ENABLED' ? $this->settings->smtpEnabled() : self::isOn($value),
                'from_interface' => $this->settings->override($name) !== null,
                // Value of the environment file, shown as the default (never a secret's).
                'environment' => $definition['type'] === 'secret' ? null : $environment,
                'environment_set' => $environment !== null && $environment !== '',
            ];
        }

        return $this->render('admin/settings.html.twig', [
            'admin_section' => 'settings',
            'groups' => $groups,
            'environment_file' => $install === 'container' ? 'patrimeter.env' : '.env.local',
            'mail_configured' => $mailConfigured,
            'subscription_settings' => $this->subscriptionMode,
            'smtp_enabled' => $this->settings->smtpEnabled(),
            'test_to' => $this->settings->value('ADMIN_EMAIL') ?? '',
            'mail_from' => $this->settings->value('MAIL_FROM') ?? '',
        ]);
    }

    #[Route('/admin/reglages', name: 'app_admin_settings_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $group = $request->request->getString('group');
        if ($group === SubscriptionMode::SETTINGS) {
            // On its own page (AdminSubscriptionController).
            throw $this->createNotFoundException();
        }
        $result = $this->settings->saveGroup($group, $request->request->all('settings'), $this->journal);
        foreach ($result['errors'] as $error) {
            $this->addFlash('error', $error);
        }
        if ($result['changed']) {
            $this->addFlash('success', t('Réglages enregistrés : ils s\'appliquent dès la page suivante.'));
        }

        return $this->redirectToRoute('app_admin_settings', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/reglages/retablir', name: 'app_admin_settings_restore_all', methods: ['POST'])]
    public function restoreAll(): Response
    {
        $charged = $this->subscriptionMode->isActive();
        $this->settings->restoreAll($this->journal);
        $this->addFlash('success', t('Tous les réglages utilisent les valeurs du système.'));
        $this->sayModeChange($charged);

        return $this->redirectToRoute('app_admin_settings', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/reglages/{name}/environnement', name: 'app_admin_setting_restore', requirements: ['name' => '[A-Z_]{3,40}'], methods: ['POST'])]
    public function restore(string $name): Response
    {
        if (!isset(InstanceSettings::DEFINITIONS[$name])) {
            throw $this->createNotFoundException();
        }
        $charged = $this->subscriptionMode->isActive();
        $this->settings->restore($name);
        $this->journal->record(AdminJournal::SETTING_RESET, $name);
        $this->addFlash('success', t('« %setting% » reprend la valeur de l\'environnement.', ['%setting%' => t(InstanceSettings::DEFINITIONS[$name]['label'])]));
        $this->sayModeChange($charged);

        return $this->redirectToRoute(InstanceSettings::DEFINITIONS[$name]['group'] === SubscriptionMode::SETTINGS ? 'app_admin_subscription' : 'app_admin_settings', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/reglages/e-mail-de-test', name: 'app_admin_settings_test_email', methods: ['POST'])]
    public function testEmail(Request $request, AccountMailer $mailer, MailDelivery $delivery): Response
    {
        $to = EmailAddress::normalize($request->request->getString('test_to'));
        if (!$this->settings->smtpEnabled()) {
            $this->addFlash('error', t('Les envois d\'e-mails sont désactivés sur ce serveur.'));
        } elseif (!$delivery->isConfigured()) {
            // Without a server, the mailer would accept the message and drop it: never announce a sending that did not happen.
            $this->addFlash('error', t('Aucun serveur d\'envoi (SMTP) n\'est configuré : renseignez-le, enregistrez, puis réessayez.'));
        } elseif ($to === null) {
            $this->addFlash('error', t('Adresse du destinataire invalide.'));
        } else {
            $error = $mailer->sendTest($to, $request->getLocale());
            if ($error === null) {
                $this->journal->record(AdminJournal::TEST_EMAIL, $to);
                $this->addFlash('success', t('E-mail de test remis au serveur d\'envoi pour %email% : vérifiez sa réception (et les indésirables).', ['%email%' => $to]));
            } else {
                $this->addFlash('error', t('L\'envoi à %email% a échoué. Réponse : %reason%', ['%email%' => $to, '%reason%' => $error]));
            }
        }

        return $this->redirectToRoute('app_admin_settings', status: Response::HTTP_SEE_OTHER);
    }

    /** A restored value may start or stop the subscription mode. */
    private function sayModeChange(bool $charged): void
    {
        foreach ($this->subscriptions->modeChanged($charged) as $message) {
            $this->addFlash($message['type'], $message['message']);
        }
    }

    private static function isOn(?string $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }
}
