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
            // Subscription of the signed-in user (Subscriptions::shownTo), and what they may do: "full", "read_only", "none".
            new TwigFunction('user_subscription', fn(): ?Subscription => ($user = $this->currentUser->authenticated()) === null ? null : $this->subscriptions->shownTo($user)),
            new TwigFunction('user_access', $this->access(...)),
        ];
    }

    private function access(): string
    {
        $user = $this->currentUser->authenticated();

        return ($user === null || $user->isDemo() ? Access::Full : $this->subscriptions->access($user->id))->value;
    }
}
