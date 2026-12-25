<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/**
 * Stripe refused a request or did not answer. The message is Stripe's own (in English): for the administrator only. Its
 * code is the HTTP status of the answer, 0 without one.
 */
final class StripeFailure extends \RuntimeException
{
    /** @param string|null $reason error code of Stripe (https://docs.stripe.com/error-codes) */
    public function __construct(string $message, int $status = 0, private readonly ?string $reason = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, $status, $previous);
    }

    /** What the request was about does not exist at Stripe, or only on another account or in the other mode. */
    public function isMissing(): bool
    {
        return $this->getCode() === 404 || $this->reason === 'resource_missing';
    }
}
