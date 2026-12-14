<?php

declare(strict_types=1);

namespace Patrimeter\Application\Game;

use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\ChallengeResult;
use Patrimeter\Domain\Game\EntryYear;
use Patrimeter\Domain\Game\FirstStep;
use Patrimeter\Domain\Game\GameFacts;
use Patrimeter\Domain\Game\HabitPyramid;
use Patrimeter\Domain\Game\SaverLevel;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Game\SaverStyle;
use Patrimeter\Domain\Game\Streak;

/**
 * The game of a user this month: each challenge measured now, the best stars ever reached (kept, never lowered), the
 * pyramid of habits (its floors and the one to work on), the entry streak and the declared style.
 */
final class GameView
{
    /**
     * @param list<ChallengeResult> $results in the order of the style, "Premiers pas" first while it is not complete
     * @param array<string, int>    $best    best stars by challenge, this month's included
     */
    public function __construct(
        public readonly GameFacts $facts,
        public readonly array $results,
        private readonly array $best,
        public readonly ?SaverStyle $style,
        public readonly bool $firstStepsHidden,
        public readonly HabitPyramid $pyramid,
    ) {}

    /** Stars shown for a challenge: the best ever reached, at most what the challenge gives now. */
    public function stars(Challenge $challenge): int
    {
        $best = $this->best[$challenge->value] ?? 0;
        foreach ($this->results as $result) {
            if ($result->challenge === $challenge) {
                return min($best, $result->maxStars());
            }
        }

        return $best;
    }

    public function totalStars(): int
    {
        return array_sum(array_map($this->stars(...), Challenge::cases()));
    }

    /** Most stars that can be earned together. */
    public function maxStars(): int
    {
        return SaverLevel::maxStars();
    }

    /** Level the stars give: read by the API only, the screens show the pyramid. */
    public function level(): SaverLevel
    {
        return SaverLevel::of($this->totalStars());
    }

    /** Highest floor of the pyramid standing this month, or null before the first month entered. */
    public function stage(): ?SaverStage
    {
        return $this->pyramid->reached();
    }

    public function streak(): Streak
    {
        return $this->facts->streak();
    }

    /** Stars kept and stars possible on a floor of the pyramid. */
    public function floorStars(SaverStage $floor): int
    {
        return array_sum(array_map($this->stars(...), $floor->challenges()));
    }

    public function floorMaxStars(SaverStage $floor): int
    {
        return array_sum(array_map(static fn(ChallengeResult $result): int => $result->maxStars(), $this->floorResults($floor)));
    }

    /** @return list<ChallengeResult> the challenges of a floor, in the order of the style */
    public function floorResults(SaverStage $floor): array
    {
        return array_values(array_filter($this->results, static fn(ChallengeResult $result): bool => in_array($result->challenge, $floor->challenges(), true)));
    }

    /** The card of a challenge: its kept stars, its rail and what is missing for the next star. */
    public function card(ChallengeResult $result): ChallengeCard
    {
        $remaining = $result->challenge === Challenge::FirstSteps
            ? array_values(array_filter(FirstStep::cases(), fn(FirstStep $step): bool => !$step->isDone($this->facts)))
            : [];

        return new ChallengeCard($result, $this->stars($result->challenge), $remaining);
    }

    /** The months of a calendar year, as the entry streak sees them. */
    public function entryYear(int $year): EntryYear
    {
        return EntryYear::of($this->facts->enteredMonths, $this->facts->month, $year);
    }

    /** First year with balances entered, this year without any. */
    public function firstYear(): int
    {
        return ($this->facts->enteredMonths[0] ?? $this->facts->month)->year;
    }
}
