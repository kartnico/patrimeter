<?php

declare(strict_types=1);

namespace Patrimeter\Application\Simulation;

use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Application\Calendar;
use Patrimeter\Application\OfName;
use Patrimeter\Application\PropertyPortfolio;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\SplitRule;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomeLossSimulator;
use Patrimeter\Domain\Simulation\PropertyAsset;
use Patrimeter\Domain\Simulation\ScenarioPreset;
use Patrimeter\Domain\Simulation\SimulationResult;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\AccountTypeRepository;
use Patrimeter\Infrastructure\Persistence\SimulationScenarioRepository;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * Simulation page and monthly entry of the scenarios: the household's situation this month (budget in force and
 * wealth), the ready-made scenarios and those the user saved, each with its outcome. Nothing here changes the user's
 * data but their own scenarios.
 *
 * @phpstan-type Card array{key: string, preset: bool, label: string|TranslatableMessage, scenario: IncomeLossScenario, result: ?SimulationResult}
 */
final class IncomeSimulation
{
    /** Account types of paper real estate: shares sold back, never a property to let out. */
    private const array PAPER_REAL_ESTATE = ['scpi', 'opci', 'siic', 'sci'];

    public function __construct(
        private readonly HouseholdBudget $budget,
        private readonly AccountTypeRepository $types,
        private readonly PropertyPortfolio $properties,
        private readonly SimulationScenarioRepository $scenarios,
        private readonly Calendar $calendar,
    ) {}

    /**
     * Situation of the household this month: the budget in force (each adult's income, needs, wants and savings),
     * the levels of the pyramid and the properties net of their loans. Null without a tax household or a budget.
     */
    public function situation(UserId $owner): ?HouseholdSituation
    {
        $month = $this->calendar->currentMonth();
        $view = $this->budget->view($owner, $month);
        if ($view->household === null || $view->budget === null || $view->overview === null || $view->netWorth === null) {
            return null;
        }
        $household = $view->household;
        $budget = $view->budget;
        $incomes = [];
        foreach ($household->adultIds() as $adult) {
            $incomes[$adult] = $budget->income($adult);
        }
        $codes = array_column($this->types->all(), 'code', 'id');
        $properties = [];
        foreach ($this->properties->lines($owner, $month) as $line) {
            $account = $line['account'];
            if ($line['net'] > 0) {
                $mainResidence = $account->level === Level::Residence;
                $shares = !$mainResidence && in_array($codes[$account->typeId] ?? '', self::PAPER_REAL_ESTATE, true);
                $properties[] = new PropertyAsset($account->name, $mainResidence, $line['net'], $shares);
            }
        }
        $wealth = $view->netWorth;

        return new HouseholdSituation(
            $month,
            $household->adults,
            $incomes,
            max(0, $view->overview->income - array_sum($incomes)),
            $view->overview->groupTotal(BudgetGroup::Needs),
            $view->overview->groupTotal(BudgetGroup::Wants),
            $view->overview->groupTotal(BudgetGroup::Savings),
            $wealth->level(Level::Precaution)->net(),
            $wealth->level(Level::FondsEuros)->net(),
            $wealth->level(Level::Actions)->net(),
            $wealth->level(Level::Exotique)->net(),
            $properties,
            $wealth->liabilities() > 0,
            $household->isCouple() && $budget->splitRule === SplitRule::Fixed ? $budget->firstAdultShare : null,
            $wealth->net(),
        );
    }

    /**
     * Cards of the Simulation page: the ready-made scenarios, then the user's own.
     *
     * @return list<Card>
     */
    public function cards(UserId $owner, HouseholdSituation $situation): array
    {
        return [...$this->presetCards($situation), ...$this->savedCards($owner, $situation)];
    }

    /**
     * The ready-made scenarios, on the main earner.
     *
     * @return list<Card>
     */
    public function presetCards(HouseholdSituation $situation): array
    {
        $cards = [];
        foreach (ScenarioPreset::cases() as $preset) {
            $scenario = $preset->scenario($situation);
            $name = $situation->name($scenario->adult);
            $cards[] = [
                'key' => $preset->value,
                'preset' => true,
                'label' => t($preset->label(), ['%name%' => $name, '%of_name%' => new OfName($name)]),
                'scenario' => $scenario,
                'result' => IncomeLossSimulator::simulate($situation, $scenario),
            ];
        }

        return $cards;
    }

    /**
     * The user's own scenarios. One about an adult who left the household gets no result.
     *
     * @return list<Card>
     */
    public function savedCards(UserId $owner, HouseholdSituation $situation): array
    {
        $cards = [];
        foreach ($this->scenarios->all($owner) as $scenario) {
            $cards[] = [
                'key' => (string) $scenario->id,
                'preset' => false,
                'label' => $scenario->name,
                'scenario' => $scenario,
                'result' => $situation->hasAdult($scenario->adult) ? IncomeLossSimulator::simulate($situation, $scenario) : null,
            ];
        }

        return $cards;
    }

    /** Starting point of a new scenario: the first ready-made one, unnamed. */
    public function blank(HouseholdSituation $situation): IncomeLossScenario
    {
        return ScenarioPreset::ReducedYear->scenario($situation);
    }

    public function find(UserId $owner, int $id): ?IncomeLossScenario
    {
        return $this->scenarios->find($owner, $id);
    }

    /**
     * A saved scenario as it is shown and changed: one about an adult who left the household is shown on the main
     * earner, until saved again. Null if the user has no such scenario.
     */
    public function saved(UserId $owner, int $id, HouseholdSituation $situation): ?IncomeLossScenario
    {
        $saved = $this->scenarios->find($owner, $id);
        if ($saved === null || $situation->hasAdult($saved->adult)) {
            return $saved;
        }

        return new IncomeLossScenario($saved->id, $saved->name, $situation->mainEarner(), $saved->periods, $saved->afterCents, $saved->pauseSavings, $saved->wantsCutPercent);
    }

    public function isFull(UserId $owner): bool
    {
        return $this->scenarios->count($owner) >= SimulationScenarioRepository::MAX_SCENARIOS;
    }

    public function create(UserId $owner, IncomeLossScenario $scenario): void
    {
        $this->scenarios->create($owner, $scenario);
    }

    public function update(UserId $owner, IncomeLossScenario $scenario): void
    {
        $this->scenarios->update($owner, $scenario);
    }

    public function delete(UserId $owner, int $id): void
    {
        $this->scenarios->delete($owner, $id);
    }
}
