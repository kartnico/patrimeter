<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** What a user may do on an instance that charges for its access. */
enum Access
{
    /** Subscription running, or access offered by the administrator. */
    case Full;
    /** Subscription ended: the data can still be read, exported and deleted, not changed. */
    case ReadOnly;
    /** Never subscribed: only the subscription page and one's own account. */
    case None;
}
