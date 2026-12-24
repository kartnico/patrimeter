<?php

declare(strict_types=1);

namespace Patrimeter\Application\Game;

use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\StarAction;

/** The star to aim at now, at the top of the Défis page. */
final readonly class NextStar
{
    private function __construct(
        public ChallengeCard $card,
        /** What to do now; null when there is nothing but to keep the habit next month. */
        public ?StarAction $action,
        /** Stars earned as soon as it is done; 0 if they take longer. */
        public int $gain,
    ) {}

    /**
     * Null once every star is earned, or if this account cannot earn the last ones.
     *
     * @param callable(StarAction): bool $possible whether this account can do it (a demonstration cannot do everything)
     */
    public static function of(GameView $game, callable $possible): ?self
    {
        $stars = [];
        foreach ($game->cards() as $card) {
            if (!$card->isComplete()) {
                $action = $card->action !== null && $possible($card->action) ? $card->action : null;
                $stars[] = new self($card, $action, self::gain($game, $action));
            }
        }
        usort($stars, static fn(self $a, self $b): int => $a->rank() <=> $b->rank());
        $next = $stars[0] ?? null;

        return $next?->rank()[0] === 4 ? null : $next;
    }

    /**
     * What to do when it gives the star or opens the challenge, otherwise what is still missing (French source string, with
     * the parameters of ChallengeCard::missingParameters(), and %of_month% for the current month).
     */
    public function sentence(): string
    {
        $action = $this->gain > 0 || !$this->card->result->available ? $this->action?->sentence() : null;

        return $action ?? $this->card->challenge()->missingLabel();
    }

    /** Stars that an action gives at once, beyond those already kept. */
    private static function gain(GameView $game, ?StarAction $action): int
    {
        return array_sum(array_map(static function (Challenge $challenge) use ($game): int {
            $result = $game->result($challenge);

            return max(0, $result->starsAt($result->value + 1) - $game->stars($challenge));
        }, $action?->advances() ?? []));
    }

    /**
     * What gives a star right away (0), in the order of the actions; then a habit (1), the nearest star first; then what
     * takes savings (2); then what is to be set up (3), last of all a property, which not everybody has. Nothing to do: 4.
     *
     * @return array{int, int}
     */
    private function rank(): array
    {
        return match (true) {
            $this->action !== null && $this->gain > 0 && $this->action !== StarAction::Property => [0, $this->action->position()],
            $this->card->comesWithTime() => [1, $this->card->missing() ?? 0],
            $this->card->takesSavings() => [2, 0],
            default => [$this->action === null ? 4 : 3, $this->action === StarAction::Property ? 1 : 0],
        };
    }
}
