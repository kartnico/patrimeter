<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** Stripe refused a request or did not answer. The message is Stripe's own (in English): for the administrator only. */
final class StripeFailure extends \RuntimeException
{
    /** What the request was about does not exist at Stripe, or only on another account or in the other mode. */
    public function isMissing(): bool
    {
        return $this->getCode() === 404;
    }
}
