<?php

declare(strict_types=1);

namespace Patrimeter\Application\Projection;

use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Application\Calendar;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\OwnershipShares;
use Patrimeter\Domain\Projection\ProjectionAssumptions;
use Patrimeter\Domain\Projection\ProjectionScenario;
use Patrimeter\Domain\Projection\ProjectionStart;
use Patrimeter\Domain\Projection\WealthProjection;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\OwnershipShareRepository;
use Patrimeter\Infrastructure\Persistence\ProjectionScenarioRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;

/**
 * Long-term projection of the user's own net worth (not a family's: like the goals, it reads the user's accounts):
 * where it starts this month (values of the levels, the budget in force, the years of birth of the adults), and the
 * projection with a set of assumptions. Nothing is stored here.
 */
final class LongTermProjection
{
    public function __construct(
        private readonly HouseholdBudget $budget,
        private readonly AccountRepository $accounts,
        private readonly StatementRepository $statements,
        private readonly OwnershipShareRepository $shares,
        private readonly Calendar $calendar,
        private readonly ProjectionScenarioRepository $scenarios,
    ) {}

    /**
     * Projection shown outside the Long term tab (Patrimoine: summary tile, "Et demain ?"): with the set of assumptions
     * saved last, or the starting values (no return) without any.
     *
     * @return array{view: LongTermView, set: ?ProjectionScenario}
     */
    public function preferred(UserId $owner): array
    {
        $start = $this->start($owner);
        $set = $this->scenarios->lastSaved($owner);

        return ['view' => new LongTermView($this->project($start, $set?->assumptions)), 'set' => $set];
    }

    /**
     * Starting point this month. Without a budget: no spending (no target) and no saving proposed, the projection of
     * what is already there still runs.
     */
    public function start(UserId $owner): ProjectionStart
    {
        $month = $this->calendar->currentMonth();
        $snapshot = (new NetWorthCalculator($this->accounts->all($owner), $this->statements->valuation($owner), new OwnershipShares($this->shares->all($owner))))->snapshot($month);
        $view = $this->budget->view($owner, $month);
        $overview = $view->overview;
        $birthYears = [];
        foreach ($view->household?->adultIds() ?? [] as $adult) {
            $birthYears[$adult] = $view->household?->adultBirthYear($adult);
        }
        $linked = [];
        $saving = 0;
        if ($overview !== null && $view->budget !== null) {
            $saving = $overview->groupTotal(BudgetGroup::Savings);
            foreach ($overview->categories as $category) {
                if ($category->group !== BudgetGroup::Savings) {
                    continue;
                }
                foreach ($overview->lines($category->id) as $line) {
                    $account = $line->accountId === null ? null : ($view->accounts[$line->accountId] ?? null);
                    if ($account !== null && $account->level !== Level::Residence) {
                        $linked[$account->level->value] = ($linked[$account->level->value] ?? 0) + $view->budget->amount($line->id);
                    }
                }
            }
        }

        return ProjectionStart::fromSnapshot(
            $month->year,
            $snapshot,
            $overview?->expenses(),
            $overview?->groupTotal(BudgetGroup::Needs),
            max(0, $saving),
            $linked,
            $birthYears,
        );
    }

    public function project(ProjectionStart $start, ?ProjectionAssumptions $assumptions = null): WealthProjection
    {
        return WealthProjection::run($start, $assumptions ?? ProjectionAssumptions::defaults($start->budgetSaving));
    }
}
