<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Game;

/**
 * The pyramid of habits of a user this month: five floors (SaverStage), built from the base. Each floor holds only on
 * the floors below it, so the floor under construction is the lowest one whose condition is not met. A floor already
 * built once (up to the highest floor ever reached, kept by the game) that no longer holds is to rebuild.
 */
final class HabitPyramid
{
    private function __construct(
        private readonly GameFacts $facts,
        private readonly ?SaverStage $bestEver,
    ) {}

    /** @param SaverStage|null $bestEver highest floor reached on an earlier month, as kept by the game */
    public static function of(GameFacts $facts, ?SaverStage $bestEver): self
    {
        return new self($facts, $bestEver);
    }

    /** Highest floor standing this month (it and every floor below it hold), or null before the first month entered. */
    public function reached(): ?SaverStage
    {
        return SaverStage::of($this->facts);
    }

    /** Highest floor ever reached, this month included. */
    public function best(): ?SaverStage
    {
        $reached = $this->reached();
        if ($reached === null || ($this->bestEver !== null && $this->bestEver->number() >= $reached->number())) {
            return $this->bestEver;
        }

        return $reached;
    }

    /** The floor to work on: the lowest one that does not hold; null once the five floors hold. */
    public function current(): ?SaverStage
    {
        $reached = $this->reached();

        return $reached === null ? SaverStage::Discovery : $reached->next();
    }

    public function state(SaverStage $floor): FloorState
    {
        $current = $this->current();
        if ($current === null || $floor->number() < $current->number()) {
            return FloorState::Built;
        }
        if ($floor->number() <= ($this->best()?->number() ?? 0)) {
            return FloorState::Rebuild;
        }

        return $floor === $current ? FloorState::Building : FloorState::Upcoming;
    }

    /** Floors standing this month. */
    public function builtCount(): int
    {
        return $this->reached()?->number() ?? 0;
    }

    /**
     * How far the floor to work on is: the value measured, capped at the target, and the target; null when its
     * condition is a yes or no, cannot be measured yet, or once the five floors hold.
     *
     * @return array{value: int, target: int}|null
     */
    public function measure(): ?array
    {
        return $this->current()?->measure($this->facts);
    }

    /** @return list<array{floor: SaverStage, state: FloorState}> the five floors, from the base */
    public function floors(): array
    {
        return array_map(fn(SaverStage $floor): array => ['floor' => $floor, 'state' => $this->state($floor)], SaverStage::cases());
    }
}
