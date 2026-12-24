<?php

declare(strict_types=1);

namespace Patrimeter\Application\Game;

use Patrimeter\Application\Calendar;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\ChallengeResult;
use Patrimeter\Domain\Game\FirstStep;
use Patrimeter\Domain\Game\HabitPyramid;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Game\SaverStyle;
use Patrimeter\Domain\Game\StreakNudge;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\GameRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Challenges and stars: measures the challenges this month, keeps the best stars of each one (never lowered) and the
 * floors of the pyramid of habits (standing now, highest ever reached), and gives the stars just earned, to announce them
 * after the monthly entry. Off for the whole instance with GAMIFICATION=false,
 * or for a user who turned it off.
 */
final class Game
{
    /** Savings rates offered for the savings rate challenge, in percent: the user's choice, none is suggested. */
    public const array SAVINGS_RATES = [5, 10, 15, 20, 25, 30, 40, 50];

    /** Session key set by the monthly entry: the dashboard shows the moment once, then removes it. */
    public const string MOMENT = 'game_moment';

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

    /**
     * Pyramid of habits as kept at the last measure (no challenge measured again: cheap enough for every dashboard): the
     * floor standing then, null before the first measure or the first month entered, and the stars kept. Null when the
     * challenges are off.
     *
     * @return array{floor: ?SaverStage, stars: int}|null
     */
    public function keptPyramid(UserId $owner): ?array
    {
        if (!$this->instanceEnabled) {
            return null;
        }
        // One reading of the settings: this runs on every page of the net worth.
        $settings = $this->repository->settings($owner);
        if (!$settings['enabled']) {
            return null;
        }

        return ['floor' => $settings['floor'], 'stars' => array_sum($this->repository->stars($owner))];
    }

    /**
     * The first-steps card of the dashboard: the steps done, then those left to do (often the monthly entry alone) at the
     * bottom of the list. Null once the five steps are done (a star each, kept), when the user hid the card or turned the
     * challenges off. Measures the first steps only: the dashboard does not pay for the other challenges.
     *
     * @return list<array{step: FirstStep, done: bool}>|null
     */
    public function firstSteps(UserId $owner): ?array
    {
        $settings = $this->repository->settings($owner);
        $best = $this->repository->stars($owner)[Challenge::FirstSteps->value] ?? 0;
        $total = count(FirstStep::cases());
        if (!$this->instanceEnabled || !$settings['enabled'] || $settings['first_steps_hidden'] || $best >= $total) {
            return null;
        }
        $facts = $this->facts->firstStepFacts($owner, $this->calendar->currentMonth());
        $steps = array_map(static fn(FirstStep $step): array => ['step' => $step, 'done' => $step->isDone($facts)], FirstStep::cases());
        $done = array_filter($steps, static fn(array $step): bool => $step['done']);
        $left = array_filter($steps, static fn(array $step): bool => !$step['done']);
        if (count($done) > $best) {
            $this->repository->raise($owner, Challenge::FirstSteps, count($done), $this->calendar->today());
        }

        return $left === [] ? null : [...$done, ...$left];
    }

    /**
     * What the dashboard shows once after the monthly entry: the game measured now, and the stars earned since the last
     * announcement, claimed (records reached on earlier visits included). Null when the challenges are off.
     *
     * @return array{game: GameView, stars: list<array{challenge: Challenge, stars: int, max: int}>}|null
     */
    public function moment(UserId $owner): ?array
    {
        if (!$this->isEnabled($owner)) {
            return null;
        }
        $view = $this->view($owner);
        $pending = $this->repository->claimAnnouncements($owner);
        $stars = [];
        foreach ($view->results as $result) {
            $earned = $pending[$result->challenge->value] ?? null;
            if ($earned !== null) {
                $stars[] = ['challenge' => $result->challenge, 'stars' => $earned, 'max' => $result->maxStars()];
            }
        }

        return ['game' => $view, 'stars' => $stars];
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

    /** Saver style the user declared; null: none. */
    public function style(UserId $owner): ?SaverStyle
    {
        return $this->repository->settings($owner)['style'];
    }

    public function setStyle(UserId $owner, ?SaverStyle $style): void
    {
        $this->repository->saveStyle($owner, $style);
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

    public function setFirstStepsHidden(UserId $owner, bool $hidden): void
    {
        $this->repository->saveFirstStepsHidden($owner, $hidden);
    }

    /** Measures the challenges, keeps new records and the floors of the pyramid, without claiming the announcements. */
    public function view(UserId $owner): GameView
    {
        $settings = $this->repository->settings($owner);
        $facts = $this->facts->facts($owner, $this->calendar->currentMonth(), $settings['savings_rate_target']);
        $best = $this->repository->stars($owner);
        $results = [];
        foreach (Challenge::cases() as $challenge) {
            $result = $challenge->evaluate($facts);
            $results[$challenge->value] = $result;
            $stars = $result->stars();
            if ($stars > ($best[$challenge->value] ?? 0)) {
                $this->repository->raise($owner, $challenge, $stars, $this->calendar->today());
                $best[$challenge->value] = $stars;
            }
        }
        $pyramid = HabitPyramid::of($facts, $settings['best_floor']);
        if ($pyramid->reached() !== $settings['floor'] || $pyramid->best() !== $settings['best_floor']) {
            $this->repository->saveFloors($owner, $pyramid->reached(), $pyramid->best());
        }
        $order = $settings['style']?->order() ?? SaverStyle::defaultOrder();
        $firstSteps = $results[Challenge::FirstSteps->value];
        $ordered = array_map(static fn(Challenge $challenge): ChallengeResult => $results[$challenge->value], $order);
        $ordered = ($best[Challenge::FirstSteps->value] ?? 0) < $firstSteps->maxStars() ? [$firstSteps, ...$ordered] : [...$ordered, $firstSteps];

        return new GameView($facts, $ordered, $best, $settings['style'], $settings['first_steps_hidden'], $pyramid);
    }
}
