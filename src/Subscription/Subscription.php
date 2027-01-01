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
        /** Last change or reading at Stripe (UTC timestamp); null without a row. */
        public ?string $checkedAt = null,
        /** What each period costs, in cents: known right after a reading at Stripe, never kept here. */
        public ?int $price = null,
        public ?Period $period = null,
        /** When the contract was made (UTC timestamp). */
        public ?string $startedAt = null,
        /** What the user asked last about this contract. */
        public ?EndingRequest $ending = null,
    ) {}

    public function withStatus(SubscriptionStatus $status): self
    {
        return new self($status, $this->customer, $this->subscription, $this->checkout, $this->periodEnd, $this->renews, $this->checkedAt, startedAt: $this->startedAt, ending: $this->ending);
    }

    public function withCheckout(?string $checkout): self
    {
        return new self($this->status, $this->customer, $this->subscription, $checkout, $this->periodEnd, $this->renews, $this->checkedAt, startedAt: $this->startedAt, ending: $this->ending);
    }

    public function withCheckedAt(string $checkedAt): self
    {
        return new self($this->status, $this->customer, $this->subscription, $this->checkout, $this->periodEnd, $this->renews, $checkedAt, $this->price, $this->period, $this->startedAt, $this->ending);
    }

    /** No further payment, whatever is asked; going back on the contract also ends the access at once. */
    public function withEnding(EndingRequest $ending): self
    {
        $status = $ending->what === ContractEnd::Withdrawal ? SubscriptionStatus::Ended : $this->status;

        return new self($status, $this->customer, $this->subscription, $this->checkout, $this->periodEnd, false, $this->checkedAt, $this->price, $this->period, $this->startedAt, $ending);
    }
}
