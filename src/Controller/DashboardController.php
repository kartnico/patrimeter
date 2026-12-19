<?php

declare(strict_types=1);

namespace Patrimeter\Controller;

use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Application\Calendar;
use Patrimeter\Application\Family\FamilyPortfolio;
use Patrimeter\Application\Game\Game;
use Patrimeter\Application\Indicators\CustomIndicators;
use Patrimeter\Application\Projection\LongTermProjection;
use Patrimeter\Application\PropertyPortfolio;
use Patrimeter\Domain\Account;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\PyramidAdvice;
use Patrimeter\Domain\RecommendedAllocation;
use Patrimeter\Domain\Trend;
use Patrimeter\Domain\WealthDistribution;
use Patrimeter\Domain\WorldWealthDistribution;
use Patrimeter\Domain\YearToDate;
use Patrimeter\Http\HistoryChart;
use Patrimeter\Http\PerimeterSelection;
use Patrimeter\Http\PersonSelection;
use Patrimeter\Security\CurrentUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Dashboard: pyramid, net total, changes over one month and over one year, position among French households
 * (WealthDistribution) and among the world's adults (WorldWealthDistribution), split of the investments compared
 * with the allocation benchmark (RecommendedAllocation), and recommendations: emergency savings relative to the
 * spending of the month's budget, pyramid rules (PyramidAdvice). Without any account, the welcome choices; then the
 * first-steps card of the challenges until they are done. For the user's own accounts, one person of the household can
 * be chosen (PersonSelection): the pyramid and its figures are then their part of each account (Holder).
 */
final class DashboardController extends AbstractController
{
    private const int MONTHS_IN_YEAR = 12;
    /** Day of the month from which the balances of the month not entered yet are pointed out. */
    private const int ENTRY_DUE_DAY = 20;

    public function __construct(
        private readonly Calendar $calendar,
        private readonly CurrentUser $currentUser,
        private readonly HouseholdBudget $budget,
        private readonly FamilyPortfolio $family,
        private readonly PerimeterSelection $perimeters,
        private readonly PersonSelection $people,
        private readonly HistoryChart $history,
        private readonly Game $game,
        private readonly CustomIndicators $indicators,
        private readonly LongTermProjection $longTerm,
    ) {}

    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function show(Request $request): Response
    {
        $current = $this->calendar->currentMonth();
        $month = MonthQuery::from($request, $current);
        // Up to next month, as the entries: balances entered in advance can be looked at.
        if ($month->compare($current->next()) > 0) {
            return $this->redirectToRoute('app_dashboard', status: Response::HTTP_SEE_OTHER);
        }

        $owner = $this->currentUser->id();
        // Family account: the family, a member or this account (perimeter kept in the session).
        $selection = $this->perimeters->resolve($request, $owner);
        $perimeter = $selection['perimeter'];
        $portfolio = $this->family->portfolio($owner, $perimeter);
        // No account yet: the page stays on the current month, the one where the first accounts are created.
        if ($portfolio->accounts === [] && !$month->equals($current)) {
            return $this->redirectToRoute('app_dashboard', status: Response::HTTP_SEE_OTHER);
        }
        // One person of the household (own accounts only): their part of each account.
        $people = $perimeter->isOwn() ? $this->people->resolve($request, $owner) : ['person' => null, 'household' => null, 'choices' => []];
        $person = $people['person'];
        $calculator = $portfolio->calculator($person === null || $people['household'] === null ? [] : Holder::parts($portfolio->accounts, $people['household'], $person));
        // What concerns the whole household (its budget, its rank, its long term, its indicators) is left out for one person.
        $whole = $perimeter->isOwn() && $person === null;
        $snapshot = $calculator->snapshot($month);
        $previous = $calculator->snapshot($month->previous());
        $firstMonth = $calculator->firstMonth();
        $precaution = match (true) {
            $whole => $this->budget->precaution($owner, $month, $snapshot),
            $perimeter->isOwn() => $this->budget->precautionOf(null, $month, $snapshot),
            default => $this->budget->precautionOf($this->family->budget($owner, $perimeter, $month)['book'], $month, $snapshot),
        };

        // Own net worth of the current month: financial independence in the summary, and "Et demain ?" in the history.
        $longTerm = $whole && $month->equals($current) && $portfolio->accounts !== [] ? $this->longTerm->preferred($this->currentUser->id()) : null;

        return $this->render('dashboard/index.html.twig', $this->history->view($request, $calculator, $month, $longTerm['view'] ?? null) + [
            'long_term' => $longTerm['view'] ?? null,
            'long_term_set' => $longTerm['set'] ?? null,
            'month' => $month,
            'current_month' => $current,
            'last_month' => $current->next(),
            'snapshot' => $snapshot,
            'previous' => $previous,
            // Previous month (always shown) then the same month a year earlier (if data exists).
            'comparisons' => [
                $snapshot->comparedTo($previous),
                $snapshot->comparedTo($calculator->snapshot($month->addMonths(-self::MONTHS_IN_YEAR))),
            ],
            'has_accounts' => $portfolio->accounts !== [],
            // First-steps card: own wealth, accounts created, challenges on and steps left (Game).
            'first_steps' => $perimeter->isOwn() && $portfolio->accounts !== [] ? $this->game->firstSteps($owner) : null,
            // Floors of the pyramid of habits in the net worth card, with a link to them (own net worth, challenges on).
            'saver_pyramid' => $whole ? $this->game->keptPyramid($owner) : null,
            // Right after the monthly entry, once: the streak, the pyramid of habits and the stars just earned (own net
            // worth, challenges on).
            'game_moment' => $perimeter->isOwn() && $request->getSession()->remove(Game::MOMENT) !== null ? $this->game->moment($owner) : null,
            // The user's custom indicators this month, from the net worth computed above (own wealth only).
            'indicators' => $whole ? $this->indicators->valuesIn($owner, $snapshot, $previous) : [],
            // Guidance while the user has not both a property and another account (an account or a loan).
            'has_property' => array_filter($portfolio->accounts, PropertyPortfolio::isProperty(...)) !== [],
            'has_other_account' => array_filter($portfolio->accounts, static fn(Account $account): bool => !PropertyPortfolio::isProperty($account)) !== [],
            // From the 20th, the balances of the current month are still not entered: a reminder in the page.
            'entry_due' => $perimeter->isOwn() && $month->equals($current) && $snapshot->enteredCount === 0 && $snapshot->carriedCount > 0
                && (int) $this->calendar->now()->format('j') >= self::ENTRY_DUE_DAY,
            'perimeters' => $selection['choices'],
            'people' => $people['choices'],
            'person' => $person,
            'own' => $perimeter->isOwn(),
            'account_members' => $portfolio->members,
            // Month without data before the first statement: offer to go there directly.
            'first_month' => $firstMonth !== null && $month->compare($firstMonth) < 0 ? $firstMonth : null,
            'data_first_month' => $firstMonth,
            'prev_month' => $month->previous(),
            'next_month' => $month->compare($current->next()) < 0 ? $month->next() : null,
            'wealth_rank' => $snapshot->hasData() && $person === null ? WealthDistribution::rank($snapshot->net()) : null,
            'wealth_quantiles' => WealthDistribution::QUANTILES,
            'wealth_source' => WealthDistribution::SOURCE,
            'wealth_source_url' => WealthDistribution::SOURCE_URL,
            'wealth_reference' => WealthDistribution::REFERENCE,
            'allocation' => $snapshot->hasData() ? RecommendedAllocation::compare($snapshot) : null,
            // Put into or taken out of each level since the start of the year (savings of the year).
            'year_to_date' => YearToDate::of($snapshot, $calculator->snapshot(...)),
            // Change of the net worth over 3, 6 and 12 months, compared with the period before.
            'trends' => $snapshot->hasData() ? Trend::changes(static function (Month $m) use ($calculator): ?int {
                $past = $calculator->snapshot($m);

                return $past->hasData() ? $past->net() : null;
            }, $month) : [],
            'precaution' => $precaution['coverage'],
            'precaution_budgeted' => $precaution['budgeted'],
            'advice' => PyramidAdvice::of($snapshot, $precaution['coverage']),
            'allocation_source' => RecommendedAllocation::SOURCE,
            'allocation_source_url' => RecommendedAllocation::SOURCE_URL,
            'world_rank' => $snapshot->hasData() && $person === null ? WorldWealthDistribution::rank($snapshot->net()) : null,
            'world_thresholds' => WorldWealthDistribution::thresholds(),
            'world_usd_per_eur' => number_format(WorldWealthDistribution::USD_PER_EUR / 10_000, 4, $request->getLocale() === 'en' ? '.' : ',', ''),
            'world_source' => WorldWealthDistribution::SOURCE,
            'world_source_url' => WorldWealthDistribution::SOURCE_URL,
            'world_reference' => WorldWealthDistribution::REFERENCE,
        ]);
    }
}
