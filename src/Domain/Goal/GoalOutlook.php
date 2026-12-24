<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Goal;

/**
 * What the target of a savings goal will be made of in its target month (pure), in cents: what is saved already, what
 * the pace of the last months adds until then, and what will still be missing; or what goes beyond the target. The page
 * draws it as a flow (Twig\GoalFlowSvg): saved + coming + missing = target + spare.
 */
final readonly class GoalOutlook
{
    private function __construct(
        public int $target,
        public int $saved,
        public int $coming,
        public int $missing,
        public int $spare,
        /** Share of the target already saved, in percent (GoalProgress::percent()). */
        private int $percent,
    ) {}

    /** Null without a target, or if the perimeter owes more than it owns: there is no flow to draw. */
    public static function of(GoalProgress $progress): ?self
    {
        $target = $progress->goal->targetCents;
        $saved = $progress->value;
        if ($target <= 0 || $saved < 0) {
            return null;
        }
        $coming = max(0, ($progress->valueInTargetMonth() ?? $saved) - $saved);
        $gap = $target - $saved - $coming;

        return new self($target, $saved, $coming, max(0, $gap), max(0, -$gap), $progress->percent());
    }

    /**
     * Shares of the target, in percent: they add up to 100. What is saved is rounded down, as on the rest of the page
     * (100 % once the target is reached, not before); what is coming and what is missing divide up the rest.
     *
     * @return array{saved: int, coming: int, missing: int}
     */
    public function shares(): array
    {
        $rest = 100 - $this->percent;
        $useful = $this->coming - $this->spare;
        $coming = $this->missing + $useful <= 0 ? 0 : (int) round($rest * $useful / ($this->missing + $useful));

        return ['saved' => $this->percent, 'coming' => $coming, 'missing' => $rest - $coming];
    }
}
