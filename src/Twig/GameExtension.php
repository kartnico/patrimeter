<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Application\Game\Game;
use Patrimeter\Application\Game\GameView;
use Patrimeter\Application\Game\NextStar;
use Patrimeter\Domain\Game\SaverStyle;
use Patrimeter\Domain\Game\StarAction;
use Patrimeter\Security\CurrentUser;
use Patrimeter\Security\DemoGuard;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Challenges in the templates: whether they are shown to the signed-in user (instance setting and their own choice, for
 * the Défis item of the main navigation and the first-steps card), the saver style they declared (profile page), the
 * medal of a challenge, the ring of all the stars, the star to aim at now and the pages where stars are earned.
 */
final class GameExtension extends AbstractExtension implements ResetInterface
{
    /** Page of each action towards a star (StarAction); choosing a savings rate has none: the Défis page asks for it. */
    private const array ROUTES = [
        StarAction::Household->value => 'app_budget_household',
        StarAction::Accounts->value => 'app_welcome_express',
        StarAction::MonthEntered->value => 'app_entry',
        StarAction::MonthCompleted->value => 'app_entry',
        StarAction::BudgetEntered->value => 'app_budget_entry',
        StarAction::Goal->value => 'app_goal_new',
        StarAction::Passkey->value => 'app_security_signin',
        StarAction::Property->value => 'app_property_new',
        StarAction::SeeBudget->value => 'app_budget',
        StarAction::SeeGoals->value => 'app_goals',
        StarAction::SeeLoans->value => 'app_accounts',
    ];

    private ?bool $enabled = null;

    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly Game $game,
    ) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('game_enabled', $this->isEnabled(...)),
            new TwigFunction('game_offered', $this->game->isOffered(...)),
            new TwigFunction('saver_style', $this->style(...)),
            new TwigFunction('medal', MedalSvg::render(...), ['is_safe' => ['html']]),
            new TwigFunction('star_ring', StarRingSvg::render(...), ['is_safe' => ['html']]),
            new TwigFunction('star_route', $this->route(...)),
            new TwigFunction('next_star', fn(GameView $game): ?NextStar => NextStar::of($game, fn(StarAction $action): bool => $action === StarAction::SavingsRate || $this->route($action->value) !== null)),
        ];
    }

    #[\Override]
    public function reset(): void
    {
        $this->enabled = null;
    }

    public function style(): ?SaverStyle
    {
        $user = $this->currentUser->authenticated();

        return $user === null ? null : $this->game->style($user->id);
    }

    /** Route where an action (StarAction or FirstStep) is done; null without one, or if a demonstration cannot go there. */
    public function route(string $action): ?string
    {
        $route = self::ROUTES[$action] ?? null;

        return $route !== null && DemoGuard::allows($this->currentUser->authenticated(), $route) ? $route : null;
    }

    /** Computed once per request. */
    public function isEnabled(): bool
    {
        if ($this->enabled === null) {
            $user = $this->currentUser->authenticated();
            $this->enabled = $user !== null && $user->isReady() && $this->game->isEnabled($user->id);
        }

        return $this->enabled;
    }
}
