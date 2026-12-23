<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Http\ApiService;
use Patrimeter\Http\Flash;
use Patrimeter\Security\Api\ApiSubscriber;
use Patrimeter\Security\CurrentUser;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\Translation\t;

/**
 * On an instance that charges for its access, before any controller: a user who never subscribed is taken to the
 * subscription page; once the subscription is over, the data can still be read and exported, not changed. The API and the
 * MCP service follow the same rule (402). One's own account always stays within reach: securing it, exporting the data,
 * deleting it. Demonstration accounts are not concerned.
 */
final class SubscriptionGate implements EventSubscriberInterface
{
    /** Pages open without a subscription. */
    private const string OPEN = '/\Aapp_(subscription|security|passkey|totp|vault|recovery_key|access_token_revoke|data_export|data_reset|reminder_unsubscribe|password|logout|theme|locale|csp)/';

    /** After AccountGateSubscriber (6), whose steps come first. */
    private const int PRIORITY = 5;

    public function __construct(
        private readonly SubscriptionMode $mode,
        private readonly Subscriptions $subscriptions,
        private readonly CurrentUser $currentUser,
        private readonly UrlGeneratorInterface $urls,
    ) {}

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', self::PRIORITY]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$this->mode->isActive()) {
            return;
        }
        $user = $this->currentUser->authenticated();
        $api = ApiService::endpointOf($request) !== null;
        if ($user === null || $user->isDemo() || (!$api && preg_match(self::OPEN, $request->attributes->getString('_route')) === 1)) {
            return;
        }
        $access = $this->subscriptions->access($user->id);
        $writes = $api ? ApiSubscriber::writes($request) : !$request->isMethodSafe();
        if ($access === Access::Full || ($access === Access::ReadOnly && !$writes)) {
            return;
        }
        if ($api) {
            $event->setResponse(new JsonResponse(['title' => 'Abonnement requis', 'status' => Response::HTTP_PAYMENT_REQUIRED], Response::HTTP_PAYMENT_REQUIRED, ['Content-Type' => 'application/problem+json']));

            return;
        }
        if ($access === Access::ReadOnly) {
            Flash::add($request, 'error', t('Votre abonnement est terminé : vos données restent consultables, mais vous ne pouvez plus les modifier.'));
        }
        $event->setResponse(new RedirectResponse($this->urls->generate('app_subscription'), Response::HTTP_SEE_OTHER));
    }
}
