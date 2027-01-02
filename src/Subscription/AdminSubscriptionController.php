<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Application\Calendar;
use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Application\Supervision\HealthReport;
use Patrimeter\Infrastructure\Supervision\Heartbeats;
use Patrimeter\Security\Admin\AdminConfirmation;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\Admin\AdminUser;
use Patrimeter\Security\RetryDelay;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/** Subscription mode, in the administration: whether it runs, and its settings on a page of their own. */
final class AdminSubscriptionController extends AbstractController
{
    public function __construct(
        private readonly SubscriptionMode $mode,
        private readonly Subscriptions $subscriptions,
        private readonly InstanceSettings $settings,
        private readonly StripeCheck $check,
    ) {}

    #[Route('/admin/reglages/abonnement', name: 'app_admin_subscription', methods: ['GET'])]
    public function index(Heartbeats $heartbeats, Calendar $calendar): Response
    {
        $values = [];
        foreach (InstanceSettings::DEFINITIONS as $name => $definition) {
            if ($definition['group'] === SubscriptionMode::SETTINGS && $definition['type'] !== 'secret') {
                $values[$name] = $this->settings->configuredValue($name) ?? '';
            }
        }

        return $this->render('subscription/admin.html.twig', [
            'admin_section' => 'settings',
            'mode' => $this->mode,
            'values' => $values,
            // The Stripe key is never shown again; one that comes from the environment is changed there.
            'key_removable' => $this->settings->override('STRIPE_SECRET_KEY') !== null,
            'counts' => $this->mode->isActive() ? array_count_values(array_map(static fn(SubscriptionStatus $status): string => $status->value, $this->subscriptions->statuses())) : [],
            'late' => $this->mode->isActive() && $calendar->now()->getTimestamp() - ($heartbeats->last(Heartbeats::SUBSCRIPTIONS) ?? 0) > HealthReport::MAINTENANCE_MAX_AGE,
            'mails' => ($this->settings->value('MAIL_FROM') ?? '') !== '',
            'withdrawals' => $this->subscriptions->withdrawals(),
        ]);
    }

    #[Route('/admin/reglages/abonnement', name: 'app_admin_subscription_save', methods: ['POST'])]
    public function save(Request $request, AdminJournal $journal, AdminConfirmation $confirmation): Response
    {
        $before = $this->mode->isActive();
        // The payments go to the account of this key: a session left open is not enough to add it, replace it or remove it.
        if ($request->request->has('remove_stripe_key')) {
            return $this->removeKey($request, $journal, $confirmation, $before);
        }
        $typed = $request->request->all('settings');
        $refused = false;
        if (!in_array($typed['STRIPE_SECRET_KEY'] ?? '', ['', $this->mode->stripeKey()], true)
            && !$this->confirms($request, $confirmation, t('La clé Stripe n\'a pas été enregistrée : le code de votre application d\'authentification manque, est incorrect ou a déjà servi.'))) {
            unset($typed['STRIPE_SECRET_KEY']);
            $refused = true;
        }
        $result = $this->settings->saveGroup(SubscriptionMode::SETTINGS, $typed, $journal);
        foreach ($result['errors'] as $error) {
            $this->addFlash('error', $error);
        }
        if ($result['changed']) {
            $this->addFlash('success', t('Réglages enregistrés : ils s\'appliquent dès la page suivante.'));
            $this->say(...$this->subscriptions->modeChanged($before));
            if ($this->mode->isActive()) {
                $this->say($this->check->run($request->getLocale()));
            }
        } elseif (!$refused && $result['errors'] === []) {
            $this->addFlash('info', t('Rien à enregistrer : aucun réglage n\'a changé.'));
        }

        return $this->redirectToRoute('app_admin_subscription', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/reglages/abonnement/essai', name: 'app_admin_subscription_test', methods: ['POST'])]
    public function test(Request $request): Response
    {
        $this->say($this->check->run($request->getLocale()));

        return $this->redirectToRoute('app_admin_subscription', status: Response::HTTP_SEE_OTHER);
    }

    /** Only a key saved in the administration: one that comes from the environment is removed there. */
    private function removeKey(Request $request, AdminJournal $journal, AdminConfirmation $confirmation, bool $before): Response
    {
        if ($this->settings->override('STRIPE_SECRET_KEY') !== null
            && $this->confirms($request, $confirmation, t('La clé Stripe n\'a pas été retirée : le code de votre application d\'authentification manque, est incorrect ou a déjà servi.'))) {
            $this->settings->restore('STRIPE_SECRET_KEY');
            $journal->record(AdminJournal::SETTING_RESET, 'STRIPE_SECRET_KEY');
            $this->addFlash('success', t('Clé Stripe retirée. Supprimez-la aussi chez Stripe, dans Clés API : elle ne servira plus à personne.'));
            $this->say(...$this->subscriptions->modeChanged($before));
        }

        return $this->redirectToRoute('app_admin_subscription', status: Response::HTTP_SEE_OTHER);
    }

    /** The admin's authenticator app has given the code typed beside the Stripe key; otherwise, why nothing was done. */
    private function confirms(Request $request, AdminConfirmation $confirmation, TranslatableInterface $refusal): bool
    {
        $admin = $this->getUser();
        $wait = $admin instanceof AdminUser ? $confirmation->refusal($request, $admin, $request->request->getString('code')) : 0;
        if ($wait !== null) {
            $this->say(['type' => 'error', 'message' => $refusal]);
            if ($wait > 0) {
                $this->say(['type' => 'error', 'message' => RetryDelay::sentence($wait)]);
            }
        }

        return $wait === null;
    }

    /** @param array{type: string, message: TranslatableInterface} ...$messages */
    private function say(array ...$messages): void
    {
        foreach ($messages as $message) {
            $this->addFlash($message['type'], $message['message']);
        }
    }
}
