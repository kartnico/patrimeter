<?php

declare(strict_types=1);

namespace Patrimeter\Security\Admin;

use Patrimeter\Http\Flash;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

use function Symfony\Component\Translation\t;

/**
 * Short admin sessions: signed out after 15 minutes without a page of the administration, and 4 hours after the
 * sign-in at the latest. Runs just before the firewall; only the admin's token is removed (a user signed in on the same
 * browser stays signed in).
 */
final class AdminSessionSubscriber implements EventSubscriberInterface
{
    public const int IDLE_TIMEOUT = 900;
    public const int MAX_LIFETIME = 14_400;
    /** Symfony's firewall listens with priority 8. */
    private const int PRIORITY_BEFORE_FIREWALL = 9;
    private const string LAST_ACTIVITY_KEY = '_patrimeter_admin_activity';
    private const string TOKEN_KEY = '_security_admin';

    public function __construct(private readonly ClockInterface $clock) {}

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', self::PRIORITY_BEFORE_FIREWALL]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->hasPreviousSession() || preg_match('#\A/admin(/|\z)#', $request->getPathInfo()) !== 1) {
            return;
        }
        $session = $request->getSession();
        if (!$session->has(self::TOKEN_KEY)) {
            return;
        }
        $now = $this->clock->now()->getTimestamp();
        $loginAt = self::timestamp($session->get(AdminLoginAuthenticator::LOGIN_AT_KEY));
        // No page of the administration seen since the sign-in yet: the sign-in is the last activity.
        $last = self::timestamp($session->get(self::LAST_ACTIVITY_KEY)) ?? $loginAt;
        if ($loginAt === null || $last === null || $now - $last > self::IDLE_TIMEOUT || $now - $loginAt > self::MAX_LIFETIME) {
            $session->remove(self::TOKEN_KEY);
            $session->remove(self::LAST_ACTIVITY_KEY);
            $session->remove(AdminLoginAuthenticator::LOGIN_AT_KEY);
            $session->migrate(true);
            Flash::add($request, 'info', t('Votre session d\'administration a expiré, veuillez vous reconnecter.'));

            return;
        }
        $session->set(self::LAST_ACTIVITY_KEY, $now);
    }

    private static function timestamp(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }
}
