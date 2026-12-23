<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** Period paid at once: the values are those of a recurring price at Stripe. */
enum Period: string
{
    case Month = 'month';
    case Year = 'year';
}
