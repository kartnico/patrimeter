<?php

declare(strict_types=1);

namespace Patrimeter\Subscription;

/** What a subscriber may ask about their contract. */
enum ContractEnd: string
{
    /** To stop at the end of the period paid. */
    case Cancellation = 'cancellation';
    /** To go back on a contract just made, as if it had never been: it stops at once, and what was paid is paid back. */
    case Withdrawal = 'withdrawal';
}
