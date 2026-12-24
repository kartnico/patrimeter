<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

/**
 * Where a challenge stands this month: the value measured, the thresholds of its stars (same unit, ascending) and the
 * stars they give. "Available" is false when the data needed is missing (no budget, no goal): the challenge then says
 * what to do first.
 */
final class ChallengeResult
{
    /**
     * @param non-empty-list<int>       $thresholds value needed for the first, second… star
     * @param array<string, string|int> $parameters of the progress sentence (Challenge::progressLabel())
     */
    public function __construct(
        public readonly Challenge $challenge,
        public readonly int $value,
        public readonly array $thresholds,
        public readonly bool $available = true,
        public readonly array $parameters = [],
    ) {}

    /** @return array<string, string|int> parameters of Challenge::progressLabel(), the value measured included */
    public function messageParameters(): array
    {
        return ['%count%' => $this->value] + $this->parameters;
    }

    /** Stars given by the value measured this month (the best ones ever reached are kept apart). */
    public function stars(): int
    {
        return $this->available ? $this->starsAt($this->value) : 0;
    }

    /** Stars that another value would give. */
    public function starsAt(int $value): int
    {
        return count(array_filter($this->thresholds, static fn(int $threshold): bool => $value >= $threshold));
    }

    public function maxStars(): int
    {
        return count($this->thresholds);
    }
}
