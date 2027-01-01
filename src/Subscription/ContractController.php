<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Security\CurrentUser;
use Patrimeter\Security\User;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

use function Symfony\Component\Translation\t;

/**
 * Terms of sale of the instance, and the two ways out of a subscription: stopping it, or going back on it in the first
 * days. Both follow the steps of the French consumer code (D. 215-1 to D. 215-3, D. 221-5): the subscriber gives their
 * name, checks a summary, then confirms; an e-mail says at once that it is taken into account.
 */
final class ContractController extends AbstractController
{
    /** First and last name: valid UTF-8, no control character. */
    private const string NAME = '/\A[^\p{Cc}]{2,80}\z/u';

    public function __construct(
        private readonly SubscriptionMode $mode,
        private readonly Subscriptions $subscriptions,
        private readonly CurrentUser $currentUser,
        private readonly RateLimiterFactoryInterface $stripeLimiter,
        private readonly LoggerInterface $logger,
    ) {}

    /** To be read before subscribing, so without an account either. */
    #[Route('/inscription/conditions', name: 'app_terms', methods: ['GET'])]
    public function terms(Request $request): Response
    {
        $terms = $this->mode->isActive() ? $this->mode->terms($request->getLocale()) : null;

        return $this->render('subscription/terms.html.twig', ['terms' => $terms ?? throw $this->createNotFoundException()]);
    }

    #[Route('/securite/abonnement/resilier', name: 'app_subscription_cancel', methods: ['GET', 'POST'])]
    public function cancel(Request $request): Response
    {
        return $this->end($request, ContractEnd::Cancellation);
    }

    #[Route('/securite/abonnement/renoncer', name: 'app_subscription_withdraw', methods: ['GET', 'POST'])]
    public function withdraw(Request $request): Response
    {
        return $this->end($request, ContractEnd::Withdrawal);
    }

    #[Route('/securite/abonnement/reprendre', name: 'app_subscription_resume', methods: ['POST'])]
    public function resume(): Response
    {
        $user = $this->subscriber();
        if (!$this->mayAskStripe($user)) {
            $this->addFlash('error', t('Trop de demandes. Réessayez dans une minute.'));
        } else {
            try {
                $this->subscriptions->resume($user->id);
            } catch (StripeFailure $failure) {
                $this->logger->error('Stripe: {reason}', ['reason' => $failure->getMessage()]);
                $this->addFlash('error', t('Le service de paiement ne répond pas. Réessayez dans quelques minutes ; si cela dure, prévenez l\'administrateur.'));
            }
        }

        return $this->redirectToRoute('app_subscription', status: Response::HTTP_SEE_OTHER);
    }

    private function end(Request $request, ContractEnd $what): Response
    {
        $user = $this->subscriber();
        $subscription = $this->subscriptions->of($user->id);
        if (!$this->subscriptions->mayEnd($subscription, $what)) {
            $this->addFlash('error', $what === ContractEnd::Cancellation
                ? t('Il n\'y a plus d\'abonnement à résilier.')
                : t('Le délai pour renoncer à ce contrat est passé. Vous pouvez toujours le résilier.'));

            return $this->redirectToRoute('app_subscription', status: Response::HTTP_SEE_OTHER);
        }
        $name = trim($request->request->getString('name'));
        // "check": the summary; "confirm": done; anything else: the form, filled in again to change the name.
        $step = $request->isMethod('POST') ? $request->request->getString('step') : '';
        $wrong = in_array($step, ['check', 'confirm'], true) && preg_match(self::NAME, $name) !== 1;
        if ($step === 'confirm' && !$wrong) {
            return $this->confirmed($user, $what, $name);
        }

        return $this->render('subscription/end.html.twig', [
            'withdrawal' => $what === ContractEnd::Withdrawal,
            'route' => $what === ContractEnd::Withdrawal ? 'app_subscription_withdraw' : 'app_subscription_cancel',
            'subscription' => $subscription,
            'deadline' => $this->subscriptions->withdrawalDeadline($subscription)?->format('Y-m-d'),
            'host' => $this->mode->host(),
            'email' => $user->hasEmailAddress() ? (string) $user->email : null,
            'name' => $name,
            'checked' => $step === 'check' && !$wrong,
            'wrong' => $wrong,
        ], new Response(status: $wrong ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function confirmed(User $user, ContractEnd $what, string $name): Response
    {
        if (!$this->mayAskStripe($user)) {
            $this->addFlash('error', t('Trop de demandes. Réessayez dans une minute.'));

            return $this->redirectToRoute('app_subscription', status: Response::HTTP_SEE_OTHER);
        }
        $sent = $this->subscriptions->askToEnd($user, $what, $name);
        if ($sent !== null) {
            $this->addFlash($sent ? 'success' : 'error', match ([$what, $sent]) {
                [ContractEnd::Cancellation, true] => t('Votre résiliation est enregistrée : un e-mail vous la confirme.'),
                [ContractEnd::Withdrawal, true] => t('Votre rétractation est enregistrée : un e-mail vous la confirme.'),
                [ContractEnd::Cancellation, false] => t('Votre résiliation est enregistrée, mais l\'e-mail qui la confirme n\'a pas pu partir : gardez une copie de cette page.'),
                [ContractEnd::Withdrawal, false] => t('Votre rétractation est enregistrée, mais l\'e-mail qui la confirme n\'a pas pu partir : gardez une copie de cette page.'),
            });
        }

        return $this->redirectToRoute('app_subscription', status: Response::HTTP_SEE_OTHER);
    }

    /** The user, as long as there is a subscription to show them. */
    private function subscriber(): User
    {
        $user = $this->currentUser->user();

        return $this->subscriptions->shownTo($user) === null ? throw $this->createNotFoundException() : $user;
    }

    private function mayAskStripe(User $user): bool
    {
        return $this->stripeLimiter->create($user->id->value)->consume()->isAccepted();
    }
}
