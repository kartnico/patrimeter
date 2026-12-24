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
use Patrimeter\Domain\Game\StarAction;
use Patrimeter\Domain\Game\Streak;

/**
 * The game of a user this month: each challenge measured now and what to do for its next star, the best stars ever
 * reached (kept, never lowered), the pyramid of habits (its floors and the one to work on), the entry streak and the
 * declared style.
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

    /** Where a challenge stands this month. */
    public function result(Challenge $challenge): ChallengeResult
    {
        foreach ($this->results as $result) {
            if ($result->challenge === $challenge) {
                return $result;
            }
        }

        return $challenge->evaluate($this->facts);
    }

    /** Stars shown for a challenge: the best ever reached, at most what the challenge gives now. */
    public function stars(Challenge $challenge): int
    {
        return min($this->best[$challenge->value] ?? 0, $this->result($challenge)->maxStars());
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

    /** @return list<ChallengeCard> the challenges, in the order of the style */
    public function cards(): array
    {
        return array_map($this->card(...), $this->results);
    }

    /** @return list<ChallengeCard> those of a floor of the pyramid */
    public function floorCards(SaverStage $floor): array
    {
        return array_values(array_filter($this->cards(), static fn(ChallengeCard $card): bool => in_array($card->challenge(), $floor->challenges(), true)));
    }

    private function card(ChallengeResult $result): ChallengeCard
    {
        $stars = $this->stars($result->challenge);
        $remaining = $result->challenge === Challenge::FirstSteps
            ? array_values(array_filter(FirstStep::cases(), fn(FirstStep $step): bool => !$step->isDone($this->facts)))
            : [];

        return new ChallengeCard($result, $stars, $remaining, $stars >= $result->maxStars() ? null : $this->action($result, $remaining));
    }

    /**
     * What to do now towards the next star of a challenge; null when there is nothing but to keep the habit next month.
     *
     * @param list<FirstStep> $remaining first steps not done yet
     */
    private function action(ChallengeResult $result, array $remaining): ?StarAction
    {
        $facts = $this->facts;
        $entry = match (true) {
            $facts->accountCount === 0 && !$facts->hasProperty => StarAction::Accounts,
            !$facts->hasEntered($facts->month) => StarAction::MonthEntered,
            !$facts->monthComplete => StarAction::MonthCompleted,
            default => null,
        };
        $budget = match (true) {
            !$facts->hasHousehold => StarAction::Household,
            !$facts->budgetEntered => StarAction::BudgetEntered,
            default => null,
        };

        return match ($result->challenge) {
            Challenge::FirstSteps => self::firstStep($remaining),
            Challenge::Streak => $entry === StarAction::MonthCompleted ? null : $entry,
            Challenge::UpToDate => $entry,
            Challenge::Budget => $budget,
            Challenge::Security => StarAction::Passkey,
            Challenge::Precaution => $result->available ? StarAction::SeeBudget : $budget,
            Challenge::NoConsumerCredit => match (true) {
                $facts->enteredMonths === [] => $entry,
                $result->value === 0 => StarAction::SeeLoans,
                default => null,
            },
            Challenge::Goal => $result->available ? StarAction::SeeGoals : StarAction::Goal,
            Challenge::SavingsRate => match (true) {
                $facts->savingsRateTarget === null => StarAction::SavingsRate,
                !$result->available => $budget,
                $result->value === 0 => StarAction::SeeBudget,
                default => null,
            },
        };
    }

    /**
     * The first step to take: a property comes last, as not everybody has one.
     *
     * @param list<FirstStep> $remaining
     */
    private static function firstStep(array $remaining): ?StarAction
    {
        $actions = array_map(static fn(FirstStep $step): StarAction => StarAction::from($step->value), $remaining);
        $others = array_values(array_filter($actions, static fn(StarAction $action): bool => $action !== StarAction::Property));

        return $others[0] ?? $actions[0] ?? null;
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
