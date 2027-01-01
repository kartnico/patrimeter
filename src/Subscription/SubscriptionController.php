<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Security\CurrentUser;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/** Subscription of the signed-in user, a tab of My account (instances that charge for their access). */
final class SubscriptionController extends AbstractController
{
    public function __construct(
        private readonly SubscriptionMode $mode,
        private readonly Subscriptions $subscriptions,
        private readonly CurrentUser $currentUser,
        private readonly RateLimiterFactoryInterface $stripeLimiter,
        private readonly LoggerInterface $logger,
    ) {}

    /** The state read again from Stripe: right after the payment, or a change made on Stripe's page. */
    #[Route('/securite/abonnement', name: 'app_subscription', methods: ['GET'])]
    public function show(): Response
    {
        $user = $this->currentUser->user();
        $subscription = $this->subscriptions->shownTo($user) ?? throw $this->createNotFoundException();
        if ($this->mayAskStripe()) {
            try {
                $subscription = $this->subscriptions->refresh($user->id);
            } catch (StripeFailure $failure) {
                $this->report($failure);
            }
            if ($this->subscriptions->shownTo($user) === null) {
                // The mode is off, and this last subscription has just been stopped.
                $this->addFlash('success', t('Votre abonnement est résilié : vous n\'avez plus rien à payer, et l\'accès est gratuit.'));

                return $this->redirectToRoute('app_security', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('subscription/show.html.twig', [
            'subscription' => $subscription,
            'access' => $this->subscriptions->access($user->id),
            'mode' => $this->mode,
            'withdrawal_until' => $this->subscriptions->withdrawalDeadline($subscription)?->format('Y-m-d'),
        ]);
    }

    #[Route('/securite/abonnement/payer', name: 'app_subscription_pay', methods: ['POST'])]
    public function pay(Request $request): Response
    {
        if (!$this->mode->isActive()) {
            throw $this->createNotFoundException();
        }
        $period = Period::tryFrom($request->request->getString('period'));
        if ($period === null || $this->mode->price($period) === null || ($this->mode->hasTerms() && $request->request->getString('terms') !== '1')) {
            $this->addFlash('error', t('Choisissez une formule et acceptez les conditions de vente.'));

            return $this->redirectToRoute('app_subscription', status: Response::HTTP_SEE_OTHER);
        }

        return $this->leave(fn(): ?string => $this->subscriptions->pay($this->currentUser->user(), $period, $request->getLocale()));
    }

    #[Route('/securite/abonnement/gerer', name: 'app_subscription_manage', methods: ['POST'])]
    public function manage(Request $request): Response
    {
        $user = $this->currentUser->user();
        if ($this->subscriptions->shownTo($user) === null) {
            throw $this->createNotFoundException();
        }
        $page = PortalPage::tryFrom($request->request->getString('page')) ?? PortalPage::Home;

        return $this->leave(fn(): ?string => $this->subscriptions->manage($user->id, $page, $request->getLocale()));
    }

    /**
     * Back from Stripe. Public, and without a session: the browser does not send its cookie (SameSite=Strict) when
     * another site leads here; this page leads to the subscription, and the cookie then goes along.
     */
    #[Route('/securite/abonnement/retour', name: 'app_subscription_return', methods: ['GET'])]
    public function back(): Response
    {
        return $this->render('subscription/back.html.twig');
    }

    /** @param \Closure(): ?string $address page of Stripe to go to, null if there is none (any more) */
    private function leave(\Closure $address): Response
    {
        $url = null;
        if ($this->mayAskStripe()) {
            try {
                $url = $address();
            } catch (StripeFailure $failure) {
                $this->report($failure);
            }
        } else {
            $this->addFlash('error', t('Trop de demandes. Réessayez dans une minute.'));
        }

        // Through a page, not a redirection: Chromium applies the CSP form-action to what follows a form.
        return $url === null
            ? $this->redirectToRoute('app_subscription', status: Response::HTTP_SEE_OTHER)
            : $this->render('oauth/leave.html.twig', ['url' => $url, 'title' => t('Abonnement'), 'provider' => 'Stripe']);
    }

    /** Nobody can use up what Stripe allows the whole instance. */
    private function mayAskStripe(): bool
    {
        return $this->stripeLimiter->create($this->currentUser->id()->value)->consume()->isAccepted();
    }

    private function report(StripeFailure $failure): void
    {
        $this->logger->error('Stripe: {reason}', ['reason' => $failure->getMessage()]);
        $this->addFlash('error', t('Le service de paiement ne répond pas. Réessayez dans quelques minutes ; si cela dure, prévenez l\'administrateur.'));
    }
}
