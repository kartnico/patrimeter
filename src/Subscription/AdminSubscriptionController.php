<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Security\Admin\AdminJournal;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/** Subscription mode, in the administration: check of the Stripe key (the settings are saved with the others). */
final class AdminSubscriptionController extends AbstractController
{
    /** What the mode asks Stripe for, each needing its own permission of a restricted key. */
    private const array RESOURCES = ['checkout/sessions', 'subscriptions', 'billing_portal/configurations'];

    #[Route('/admin/reglages/abonnement/essai', name: 'app_admin_subscription_test', methods: ['POST'])]
    public function test(StripeClient $stripe, SubscriptionMode $mode, AdminJournal $journal): Response
    {
        try {
            foreach (self::RESOURCES as $resource) {
                $stripe->request('GET', $resource, ['limit' => 1]);
            }
            $journal->record(AdminJournal::STRIPE_TESTED);
            $this->addFlash('success', $mode->isTest()
                ? t('Stripe répond, en mode test : aucun paiement ne sera réel.')
                : t('Stripe répond, en mode production : les paiements seront réels.'));
        } catch (StripeFailure $failure) {
            $this->addFlash('error', t('Stripe refuse la demande. Réponse : %reason%', ['%reason%' => $failure->getMessage()]));
        }

        return $this->redirectToRoute('app_admin_settings', ['_fragment' => 'settings-subscription'], Response::HTTP_SEE_OTHER);
    }
}
