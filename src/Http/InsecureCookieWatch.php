<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Patrimeter\Infrastructure\Supervision\Heartbeats;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A __Host- or __Secure- cookie sent on a plain HTTP request: the browser drops it, and the sign-in fails without any
 * message. It happens behind a proxy that serves HTTPS when the application does not see it (proxy missing from
 * TRUSTED_PROXIES, or no X-Forwarded-Proto header). Written in the log at most once an hour, at the error level that
 * production writes, and reported by /sante for a day (HealthReport).
 */
final class InsecureCookieWatch implements EventSubscriberInterface
{
    /** One line an hour while the problem lasts. */
    public const int LOG_INTERVAL = 3600;

    public function __construct(
        private readonly Heartbeats $heartbeats,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        // After Symfony's session listener (-1000), which adds the session cookie.
        return [KernelEvents::RESPONSE => ['onKernelResponse', -1100]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isSecure()) {
            return;
        }
        $names = [];
        foreach ($event->getResponse()->headers->getCookies() as $cookie) {
            if (str_starts_with($cookie->getName(), '__Host-') || str_starts_with($cookie->getName(), '__Secure-')) {
                $names[] = $cookie->getName();
            }
        }
        $last = $this->heartbeats->last(Heartbeats::INSECURE_COOKIE);
        if ($names === [] || ($last !== null && $this->clock->now()->getTimestamp() - $last < self::LOG_INTERVAL)) {
            return;
        }
        $this->heartbeats->beat(Heartbeats::INSECURE_COOKIE);
        $this->logger->error(
            'Cookie {cookies} envoyé sur une requête HTTP : le navigateur le refuse et la connexion échoue. Derrière un '
            . 'proxy inverse qui sert HTTPS, ajoutez son adresse ({remote}) à TRUSTED_PROXIES et vérifiez qu\'il '
            . 'transmet X-Forwarded-Proto (reçu : {forwarded}).',
            [
                'cookies' => implode(', ', $names),
                'remote' => $request->server->getString('REMOTE_ADDR'),
                'forwarded' => $request->headers->get('X-Forwarded-Proto') ?? 'aucun',
            ],
        );
    }
}
