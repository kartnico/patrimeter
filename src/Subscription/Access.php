<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** What a user may do on an instance that charges for its access. */
enum Access: string
{
    /** Subscription running, or access offered by the administrator. */
    case Full = 'full';
    /** Subscription ended, or none but data already entered: it can still be read, exported and deleted, not changed. */
    case ReadOnly = 'read_only';
    /** Never subscribed, nothing entered: only the subscription page and one's own account. */
    case None = 'none';
}
