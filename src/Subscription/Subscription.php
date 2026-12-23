<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** A user's subscription (`subscriptions` table); without a row, a user who never subscribed. */
final readonly class Subscription
{
    public function __construct(
        public SubscriptionStatus $status = SubscriptionStatus::None,
        /** Identifiers at Stripe: customer, subscription, and payment page opened and not known to be paid yet. */
        public ?string $customer = null,
        public ?string $subscription = null,
        public ?string $checkout = null,
        /** End of the trial or of the period paid (UTC timestamp). */
        public ?string $periodEnd = null,
        /** False once the user has asked to stop at the end of the period. */
        public bool $renews = true,
    ) {}
}
