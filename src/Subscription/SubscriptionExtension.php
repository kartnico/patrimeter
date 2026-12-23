<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Patrimeter\Security\CurrentUser;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** What the shared templates show of the subscription mode: nothing while it is off. */
final class SubscriptionExtension extends AbstractExtension
{
    public function __construct(
        private readonly SubscriptionMode $mode,
        private readonly Subscriptions $subscriptions,
        private readonly CurrentUser $currentUser,
    ) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('subscription_mode', fn(): ?SubscriptionMode => $this->mode->isActive() ? $this->mode : null),
            new TwigFunction('user_subscription', $this->current(...)),
        ];
    }

    /** Subscription of the signed-in user, or null: mode off, nobody signed in, demonstration. */
    private function current(): ?Subscription
    {
        $user = $this->currentUser->authenticated();

        return $user === null || $user->isDemo() || !$this->mode->isActive() ? null : $this->subscriptions->of($user->id);
    }
}
