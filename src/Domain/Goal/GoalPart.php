<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Goal;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Level;

/** What an account, or a level of the pyramid, brings to the value of a savings goal (cents, negative for a loan). */
final readonly class GoalPart
{
    public function __construct(
        public Account|Level $source,
        public int $cents,
    ) {}
}
