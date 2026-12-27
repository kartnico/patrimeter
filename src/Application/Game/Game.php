<?php

declare(strict_types=1);

namespace Patrimeter\Application\Game;

use Patrimeter\Application\Calendar;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\HabitPyramid;
use Patrimeter\Domain\Game\StreakNudge;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\GameRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Challenges and stars: measures the challenges this month, keeps the best stars of each one (never lowered) and the highest
 * floor of the pyramid of habits ever reached. They show on the Défis page only. Off for the whole instance with
 * GAMIFICATION=false, or for a user who turned it off.
 */
final class Game
{
    /** Savings rates offered for the savings rate challenge, in percent: the user's choice, none is suggested. */
    public const array SAVINGS_RATES = [5, 10, 15, 20, 25, 30, 40, 50];

    public function __construct(
        private readonly GameFactsBuilder $facts,
        private readonly GameRepository $repository,
        private readonly Calendar $calendar,
        private readonly StatementRepository $statements,
        #[Autowire(env: 'bool:setting:GAMIFICATION')]
        private readonly bool $instanceEnabled,
    ) {}

    /** Whether the instance offers the game at all. */
    public function isOffered(): bool
    {
        return $this->instanceEnabled;
    }

    public function isEnabled(UserId $owner): bool
    {
        return $this->instanceEnabled && $this->repository->isEnabled($owner);
    }

    /** Right after a monthly entry: a star it earns is kept, even if the Défis page is only opened once the habit has stopped. */
    public function keepStars(UserId $owner): void
    {
        if ($this->isEnabled($owner)) {
            $this->view($owner);
        }
    }

    /**
     * The entry streak and what entering $month would bring, for the monthly reminder; null when the challenges are off.
     * Reads the months entered and the stars of the streak only, in clear: no session needed, no amount.
     */
    public function streakNudge(UserId $owner, Month $month): ?StreakNudge
    {
        if (!$this->isEnabled($owner)) {
            return null;
        }
        $entered = array_values(array_filter($this->statements->months($owner), static fn(Month $m): bool => $m->compare($month) < 0));

        return StreakNudge::of($entered, $month, $this->repository->streakStars($owner));
    }

    public function setEnabled(UserId $owner, bool $enabled): void
    {
        $this->repository->saveEnabled($owner, $enabled);
    }

    /** Savings rate aimed at by the savings rate challenge, chosen among SAVINGS_RATES; null (or another value): none. */
    public function setSavingsRateTarget(UserId $owner, ?int $percent): void
    {
        $this->repository->saveSavingsRateTarget($owner, in_array($percent, self::SAVINGS_RATES, true) ? $percent : null);
    }

    public function savingsRateTarget(UserId $owner): ?int
    {
        return $this->repository->settings($owner)['savings_rate_target'];
    }

    /** Measures the challenges, keeps the new records and the highest floor of the pyramid. */
    public function view(UserId $owner): GameView
    {
        $settings = $this->repository->settings($owner);
        $facts = $this->facts->facts($owner, $this->calendar->currentMonth(), $settings['savings_rate_target']);
        $best = $this->repository->stars($owner);
        $results = [];
        foreach (Challenge::cases() as $challenge) {
            $result = $challenge->evaluate($facts);
            $results[] = $result;
            $stars = $result->stars();
            if ($stars > ($best[$challenge->value] ?? 0)) {
                $this->repository->raise($owner, $challenge, $stars, $this->calendar->today());
                $best[$challenge->value] = $stars;
            }
        }
        $pyramid = HabitPyramid::of($facts, $settings['best_floor']);
        if ($pyramid->best() !== $settings['best_floor']) {
            $this->repository->saveBestFloor($owner, $pyramid->best());
        }

        return new GameView($facts, $results, $best, $pyramid);
    }
}
