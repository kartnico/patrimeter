<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/**
 * What a subscriber has asked about their contract, and when. It counts here at once; Stripe is told right after, then again
 * by the scheduled tasks as long as it does not answer.
 */
final readonly class EndingRequest
{
    public function __construct(
        public ContractEnd $what,
        /** UTC timestamp. */
        public string $at,
        /** Whether Stripe knows it. */
        public bool $done = false,
    ) {}
}
