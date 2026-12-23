<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RefreshSubscriptionsHandler
{
    public function __construct(private readonly Subscriptions $subscriptions) {}

    public function __invoke(RefreshSubscriptions $message): void
    {
        $this->subscriptions->refreshDue();
    }
}
