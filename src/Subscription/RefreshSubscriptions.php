<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** Scheduled message: read again from Stripe the subscriptions due (does nothing while the mode is off). */
final class RefreshSubscriptions {}
