<?php

declare(strict_types=1);

namespace Patrimeter\Security;

use Patrimeter\Infrastructure\Persistence\UserRepository;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Account suspended by the administrator: refused at every sign-in (password, passkey, API token), once the credentials
 * are checked, so that only whoever knows them learns about the suspension. The sessions already open end at the
 * suspension (UserAdministration).
 */
final class SuspendedAccountSubscriber implements EventSubscriberInterface
{
    /** After Symfony's credential checks (priority 0). */
    private const int PRIORITY_AFTER_CREDENTIALS = -16;

    public function __construct(private readonly UserRepository $users) {}

    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [CheckPassportEvent::class => ['refuseSuspended', self::PRIORITY_AFTER_CREDENTIALS]];
    }

    public function refuseSuspended(CheckPassportEvent $event): void
    {
        $user = $event->getPassport()->getUser();
        if ($user instanceof User && $this->users->isSuspended($user->id)) {
            throw new AccountSuspendedException();
        }
    }
}
