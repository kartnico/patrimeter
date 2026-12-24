<?php

declare(strict_types=1);

namespace Patrimeter\Application\Game;

use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\ChallengeResult;
use Patrimeter\Domain\Game\FirstStep;
use Patrimeter\Domain\Game\StarAction;

/**
 * A challenge as the Défis page shows it: a medal with the stars kept (the best ever reached), then what is still missing
 * for the next one and what can be done now. Prepared here so that the templates only display.
 */
final readonly class ChallengeCard
{
    /**
     * @param list<FirstStep> $remainingSteps first steps not done yet ("Premiers pas" only)
     * @param StarAction|null $action         what to do now towards the next star; null when only time will tell
     */
    public function __construct(
        public ChallengeResult $result,
        public int $stars,
        public array $remainingSteps = [],
        public ?StarAction $action = null,
    ) {}

    public function challenge(): Challenge
    {
        return $this->result->challenge;
    }

    public function isComplete(): bool
    {
        return $this->stars >= $this->result->maxStars();
    }

    /** State of the medal: every star earned, one at least or a first step towards it, or nothing yet. */
    public function state(): string
    {
        return match (true) {
            $this->isComplete() => 'complete',
            $this->stars > 0 || ($this->result->available && $this->result->value > 0) => 'started',
            default => 'new',
        };
    }

    /** Heading of what is missing: "Pour la 2ᵉ étoile" (French source string); null once complete. */
    public function nextStarLabel(): ?string
    {
        return match (true) {
            $this->isComplete() => null,
            $this->stars === 0 => 'Pour la 1ʳᵉ étoile',
            $this->stars === 1 => 'Pour la 2ᵉ étoile',
            $this->stars === 2 => 'Pour la 3ᵉ étoile',
            $this->stars === 3 => 'Pour la 4ᵉ étoile',
            default => 'Pour la 5ᵉ étoile',
        };
    }

    /**
     * What is still missing for the next star, from the value measured this month: at least 1, since the kept stars
     * already include every threshold reached. Null once complete, or while the challenge cannot be measured.
     */
    public function missing(): ?int
    {
        $next = $this->result->thresholds[$this->stars] ?? null;
        if ($next === null || !$this->result->available) {
            return null;
        }

        return max(1, $next - $this->result->value);
    }

    /**
     * What is left, in a number under the medal: the first steps not taken, one star each; what is missing for the next
     * star of any other challenge.
     */
    public function left(): ?int
    {
        return $this->challenge() === Challenge::FirstSteps ? count($this->remainingSteps) : $this->missing();
    }

    /** @return array<string, string|int> parameters of Challenge::missingLabel() */
    public function missingParameters(): array
    {
        return ['%count%' => $this->missing() ?? 0, '%next%' => $this->result->thresholds[$this->stars] ?? 0] + $this->result->parameters;
    }

    /** Whether the next star comes with the months, as long as the habit is kept. */
    public function comesWithTime(): bool
    {
        return $this->result->available && match ($this->challenge()) {
            Challenge::Streak, Challenge::UpToDate, Challenge::Budget => true,
            Challenge::NoConsumerCredit, Challenge::SavingsRate => $this->result->value > 0,
            Challenge::FirstSteps, Challenge::Precaution, Challenge::Goal, Challenge::Security => false,
        };
    }

    /** Whether it takes money first: to set aside, to repay a loan, or a budget that saves the rate aimed at. */
    public function takesSavings(): bool
    {
        return $this->result->available && match ($this->challenge()) {
            Challenge::Precaution, Challenge::Goal => true,
            Challenge::NoConsumerCredit, Challenge::SavingsRate => $this->result->value === 0,
            Challenge::FirstSteps, Challenge::Streak, Challenge::UpToDate, Challenge::Budget, Challenge::Security => false,
        };
    }
}
