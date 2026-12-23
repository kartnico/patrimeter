<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Application\Payload\ClosePayload;
use Patrimeter\Application\Payload\LoanLinkPayload;
use Patrimeter\Application\Payload\SharePayload;
use Patrimeter\Application\Payload\StatementPayload;
use Patrimeter\Application\PortfolioService;
use Patrimeter\Application\Transfer\DataTransfer;
use Patrimeter\Domain\Budget\BudgetLine;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Budget\SplitRule;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\Indicator\CustomIndicator;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Projection\OneOffEvent;
use Patrimeter\Domain\Projection\Pension;
use Patrimeter\Domain\Projection\ProjectionAssumptions;
use Patrimeter\Domain\Projection\ProjectionScenario;
use Patrimeter\Domain\Simulation\CreditScenario;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomePeriod;
use Patrimeter\Domain\Simulation\Purchase;
use Patrimeter\Http\LocalePreference;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\CreditScenarioRepository;
use Patrimeter\Infrastructure\Persistence\CustomIndicatorRepository;
use Patrimeter\Infrastructure\Persistence\ProjectionScenarioRepository;
use Patrimeter\Infrastructure\Persistence\SavingsGoalRepository;
use Patrimeter\Infrastructure\Persistence\SimulationScenarioRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Export of a user's data and import into the empty account of another instance. */
final class DataTransferTest extends FunctionalTestCase
{
    private const string NEWCOMER = 'nouvelle-instance@example.test';

    public function testAnExportImportedIntoAnEmptyAccountGivesTheSameData(): void
    {
        $owner = self::owner();
        $portfolio = self::service(PortfolioService::class);
        $house = self::createAccount('Maison', 'residence_principale', '2020-03-01');
        $loan = self::createAccount('Prêt de la maison', 'credit_immo_rp', '2020-03-01');
        $savings = self::createAccount('Livret clôturé', 'livret_a', '2021-01-01');
        $portfolio->saveStatement($owner, $house, '2026-10', new StatementPayload(32_000_000));
        $portfolio->saveStatement($owner, $loan, '2026-10', new StatementPayload(15_000_000));
        $portfolio->saveStatement($owner, $savings, '2022-06', new StatementPayload(500_012));
        $portfolio->saveShare($owner, $house, '2020-03', new SharePayload(500_000));
        $portfolio->linkLoan($owner, $loan, new LoanLinkPayload($house, 'own'));
        $portfolio->archiveAccount($owner, $savings, new ClosePayload('2023-01-15'));

        $this->logIn();
        $this->submit("/comptes/$house", ['name' => 'Maison', 'type_id' => (string) self::queryInt("SELECT id FROM account_types WHERE code = 'residence_principale'"), 'level_code' => 'residence', 'nature' => 'asset', 'opened_on' => '2026-11-01']);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-opened_on', 'Un solde existe');
        $export = $this->export();
        self::assertSame('patrimeter', $export['format']);
        self::assertIsArray($export['accounts']);
        self::assertCount(3, $export['accounts']);

        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('3 comptes importés, avec leurs soldes', $this->flashes());

        self::assertSame(self::comparable($export), self::comparable($this->export()), 'mêmes comptes, relevés, parts et liens');
    }

    public function testTheHouseholdBudgetTravelsWithTheExport(): void
    {
        $owner = self::owner();
        $livret = self::createAccount('Livret A', 'livret_a', '2024-01-01');
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(HouseholdBudget::class)->saveHousehold($owner, new Household([1 => 'Flo', 2 => 'Nico'], [1 => 'Eva'], 4, 2, [1 => 1985, 2 => 1983], [1 => 2008]), 'fr');
        $budgets = self::service(BudgetRepository::class);
        $lines = $budgets->lines($owner);
        $saving = $lines[11];
        $budgets->updateLine($owner, new BudgetLine($saving->id, $saving->categoryId, $saving->name, 1, $livret));
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-09'), [1 => 186_000, 2 => 414_300], [$lines[0]->id => 150_801, $saving->id => 30_000], SplitRule::Fixed, 275_000, [1 => 45_000]));
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-11'), [1 => 190_000], [$lines[0]->id => 151_000]));

        $this->logIn();
        $export = $this->export();
        self::assertSame(7, $export['version']);
        self::assertIsArray($export['budget']);
        self::assertSame(['Flo', 'Nico'], $export['budget']['adults']);
        self::assertSame([1985, 1983], $export['budget']['adult_birth_years']);
        self::assertSame([['ref' => 1, 'name' => 'Eva', 'birth_year' => 2008]], $export['budget']['children']);

        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);

        $copy = $this->export();
        self::assertSame(self::comparableBudget($export), self::comparableBudget($copy), 'même foyer, mêmes catégories, postes et montants');
        $this->client->request('GET', '/budget?mois=2026-10');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('reporté', $this->body());
    }

    public function testTheSavingsGoalsTravelWithTheExport(): void
    {
        $owner = self::owner();
        $livret = self::createAccount('Livret A', 'livret_a', '2024-01-01');
        TestUsers::unlock(static::getContainer(), $owner);
        $goals = self::service(SavingsGoalRepository::class);
        $goals->create($owner, new SavingsGoal(0, 'Apport', 2_000_000, Month::fromString('2028-06'), GoalScope::Accounts, null, [$livret], Month::fromString('2026-05'), 600_000));
        $goals->create($owner, new SavingsGoal(0, 'Précaution', 1_500_000, Month::fromString('2027-12'), GoalScope::Level, Level::Precaution, [], Month::fromString('2026-11'), 0));

        $this->logIn();
        $export = $this->export();
        self::assertIsList($export['goals']);
        self::assertCount(2, $export['goals']);

        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);

        $copy = $this->export();
        self::assertIsList($copy['goals']);
        $strip = static fn(array $goals): array => array_map(static function (mixed $goal): mixed {
            self::assertIsArray($goal);
            $goal['account_refs'] = is_array($goal['account_refs']) ? count($goal['account_refs']) : null;

            return $goal;
        }, $goals);
        self::assertSame($strip($export['goals']), $strip($copy['goals']), 'mêmes objectifs, mêmes points de départ');
    }

    public function testTheCustomIndicatorsTravelWithTheExport(): void
    {
        $owner = self::owner();
        $livret = self::createAccount('Livret A', 'livret_a', '2024-01-01');
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(CustomIndicatorRepository::class)->create($owner, new CustomIndicator(null, 'Retraite', [Level::Actions], [$livret], true));

        $this->logIn();
        $export = $this->export();
        self::assertSame([['name' => 'Retraite', 'levels' => ['actions'], 'account_refs' => [$livret], 'share_of_net_worth' => true]], $export['indicators']);

        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);

        $copy = $this->export();
        self::assertIsList($copy['indicators']);
        self::assertCount(1, $copy['indicators']);
        self::assertIsArray($copy['indicators'][0]);
        self::assertSame(['Retraite', ['actions'], true], [$copy['indicators'][0]['name'], $copy['indicators'][0]['levels'], $copy['indicators'][0]['share_of_net_worth']]);
        self::assertCount(1, (array) $copy['indicators'][0]['account_refs'], 'its account, under its new identifier');
    }

    public function testTheSimulationScenariosTravelWithTheExport(): void
    {
        $owner = self::owner();
        self::createAccount('Livret A', 'livret_a', '2024-01-01');
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(SimulationScenarioRepository::class)->create($owner, new IncomeLossScenario(0, 'Arrêt de Camille', 1, [new IncomePeriod(2_520_00, 12), new IncomePeriod(0, 6)], 4_200_00, true, 30));

        $this->logIn();
        $export = $this->export();
        $expected = [[
            'name' => 'Arrêt de Camille', 'adult' => 1,
            'periods' => [['monthly_cents' => 2_520_00, 'months' => 12], ['monthly_cents' => 0, 'months' => 6]],
            'after_cents' => 4_200_00, 'pause_savings' => true, 'wants_cut_percent' => 30,
        ]];
        self::assertSame($expected, $export['scenarios']);

        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        self::assertSame($expected, $this->export()['scenarios']);
    }

    public function testTheLongTermAssumptionsTravelWithTheExport(): void
    {
        $owner = self::owner();
        self::createAccount('Livret A', 'livret_a', '2024-01-01');
        TestUsers::unlock(static::getContainer(), $owner);
        $assumptions = new ProjectionAssumptions(25, 60_000, ['precaution' => 200, 'fonds_euros' => 250, 'actions' => 600, 'immobilier' => 300, 'exotique' => 0], 200, 400, [new Pension(1, 64, 125_000)], [new OneOffEvent('Héritage', 2030, 5_000_000, Level::Actions)]);
        self::service(ProjectionScenarioRepository::class)->create($owner, new ProjectionScenario(0, 'Temps partiel', $assumptions));
        $this->logIn();
        $export = $this->export();
        self::assertIsArray($export['projections']);
        /** @var list<array{name: string, horizon_years: int, pensions: list<array<string, int>>}> $projections */
        $projections = $export['projections'];
        self::assertSame('Temps partiel', $projections[0]['name']);
        self::assertSame(['adult' => 1, 'age' => 64, 'monthly_cents' => 125_000], $projections[0]['pensions'][0]);

        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        // A set out of bounds refuses the whole file; the same file, set right, comes in whole.
        $projections[0]['horizon_years'] = 99;
        $faulty = ['projections' => $projections] + $export;
        $this->import(json_encode($faulty, JSON_THROW_ON_ERROR));
        $this->client->followRedirect();
        self::assertStringContainsString('Hypothèses à long terme 1 : illisibles ou invalides.', $this->flashes());
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        self::assertSame($export['projections'], $this->export()['projections']);
    }

    /** A child keeps holding their account: they are renumbered by the import of the budget, so is their holder. */
    public function testTheHoldersTravelWithTheExport(): void
    {
        $owner = self::owner();
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(BudgetRepository::class)->saveHousehold($owner, new Household([Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam'], [2 => 'Léa'], nextChildId: 3));
        $accounts = self::service(AccountRepository::class);
        foreach (['Livret de Léa' => Holder::ofChild(2), 'Compte joint' => Holder::of('couple', 600_000), 'Livret A' => null] as $name => $holder) {
            $accounts->setHolder($owner, self::createAccount($name, 'livret_a', '2024-01-01'), $holder);
        }
        $this->logIn();
        $export = $this->export();
        /** @var list<array{name: string, holder: mixed}> $exported */
        $exported = $export['accounts'];
        self::assertSame(['Compte joint' => ['key' => 'couple', 'first_share' => 600_000], 'Livret A' => null, 'Livret de Léa' => ['key' => 'enfant-2']], array_column($exported, 'holder', 'name'));

        $newcomer = TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        TestUsers::unlock(static::getContainer(), $newcomer);
        $holders = [];
        foreach ($accounts->all($newcomer) as $account) {
            $holders[$account->name] = $account->holder?->payload();
        }
        self::assertSame(['Compte joint' => ['key' => 'couple', 'first_share' => 600_000], 'Livret A' => null, 'Livret de Léa' => ['key' => 'enfant-1']], $holders);
    }

    public function testTheCreditScenariosTravelWithTheExport(): void
    {
        $owner = self::owner();
        self::createAccount('Livret A', 'livret_a', '2024-01-01');
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(CreditScenarioRepository::class)->create($owner, new CreditScenario(0, 'Voiture de Sam', new Purchase(24_000_00, 4_000_00, 48, 550, -1_500)));
        $this->logIn();
        $export = $this->export();
        $expected = [['name' => 'Voiture de Sam', 'price_cents' => 24_000_00, 'down_payment_cents' => 4_000_00, 'months' => 48, 'rate_bps' => 550, 'value_change_bps' => -1_500]];
        self::assertSame($expected, $export['credits']);

        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->restoreSession([]);
        $this->logIn(self::NEWCOMER);
        // A credit out of bounds refuses the whole file; the same file, set right, comes in whole.
        $this->import(json_encode(['credits' => [['months' => 400] + $expected[0]]] + $export, JSON_THROW_ON_ERROR));
        $this->client->followRedirect();
        self::assertStringContainsString('Scénario de crédit 1 : illisible ou invalide.', $this->flashes());
        $this->import(json_encode($export, JSON_THROW_ON_ERROR));
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        self::assertSame($expected, $this->export()['credits']);
    }

    public function testAFaultyScenarioImportsNothing(): void
    {
        $this->logIn();
        $accounts = [['ref' => 1, 'name' => 'Livret A', 'type' => 'livret_a', 'level' => 'precaution', 'nature' => 'asset', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []]];
        $scenarios = [['name' => 'Trop long', 'adult' => 1, 'periods' => [['monthly_cents' => 0, 'months' => 40]], 'after_cents' => 0, 'pause_savings' => true, 'wants_cut_percent' => 0]];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts, 'budget' => null, 'goals' => [], 'indicators' => [], 'scenarios' => $scenarios], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Scénario 1 : réglages illisibles ou invalides.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'), 'all or nothing');
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios'));
    }

    /**
     * Regression (3.10.0): a file without accounts passed the "empty account" check as often as it was imported, and
     * its scenarios added up beyond the ten an export may hold. Scenarios already there now refuse it.
     */
    public function testAFileWithoutAccountsCannotAddToScenariosAlreadyThere(): void
    {
        $this->logIn();
        $scenarios = array_map(
            static fn(int $number): array => ['name' => "Scénario $number", 'adult' => 1, 'periods' => [['monthly_cents' => 0, 'months' => 6]], 'after_cents' => 0, 'pause_savings' => true, 'wants_cut_percent' => 0],
            range(1, 6),
        );
        $file = json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => [], 'budget' => null, 'goals' => [], 'indicators' => [], 'scenarios' => $scenarios], JSON_THROW_ON_ERROR);

        $this->import($file);
        self::assertSame(6, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios'));
        $this->import($file);
        $this->client->followRedirect();
        self::assertStringContainsString('L\'import se fait dans un compte encore vide : celui-ci a déjà des scénarios de simulation.', $this->flashes());
        self::assertSame(6, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios'), 'the second import adds nothing');
    }

    public function testAFaultyGoalImportsNothing(): void
    {
        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->logIn(self::NEWCOMER);
        $accounts = [['ref' => 1, 'name' => 'Livret', 'type' => 'livret_a', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []]];
        $goals = [['name' => 'Apport', 'target_cents' => 1000, 'target_month' => '2028-01', 'scope' => 'accounts', 'level' => null, 'account_refs' => [7], 'start_month' => '2026-01', 'start_cents' => 0]];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts, 'budget' => null, 'goals' => $goals], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Objectif 1 : compte inconnu du fichier.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'), 'tout ou rien');

        $goals[0]['account_refs'] = [1];
        $goals[0]['target_cents'] = -5;
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts, 'budget' => null, 'goals' => $goals], JSON_THROW_ON_ERROR));
        $this->client->followRedirect();
        self::assertStringContainsString('Objectif 1 : nom, montant, mois ou périmètre invalides.', $this->flashes());

        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts, 'budget' => null, 'goals' => 'beaucoup'], JSON_THROW_ON_ERROR));
        $this->client->followRedirect();
        self::assertStringContainsString('Objectifs d\'épargne illisibles ou trop nombreux.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM savings_goals'));
    }

    public function testAFaultyBudgetImportsNothing(): void
    {
        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->logIn(self::NEWCOMER);
        $budget = ['adults' => ['Flo'], 'children' => [], 'precaution_months' => 3, 'categories' => [
            ['name' => 'Logement', 'group' => 'needs', 'adult' => null, 'lines' => [['ref' => 1, 'name' => 'Loyer', 'child_ref' => 9, 'account_ref' => null]]],
        ], 'months' => []];
        $accounts = [['ref' => 1, 'name' => 'Livret', 'type' => 'livret_a', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []]];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts, 'budget' => $budget], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Rien n\'a été importé. Budget du foyer illisible ou invalide.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'), 'tout ou rien, comptes compris');
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM budget_households'));
    }

    public function testAccountsSharingAReferenceAreRefused(): void
    {
        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->logIn(self::NEWCOMER);
        // The loan's property and the goal's account would otherwise be whichever account came last.
        $accounts = [
            ['ref' => 7, 'name' => 'Maison', 'type' => 'residence_principale', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []],
            ['ref' => 7, 'name' => 'Livret', 'type' => 'livret_a', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []],
            ['ref' => 8, 'name' => 'Prêt', 'type' => 'credit_immo_rp', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => [], 'linked_asset_ref' => 7, 'loan_mode' => 'prorata'],
        ];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Rien n\'a été importé. Compte « Livret » : référence illisible ou déjà prise par un autre compte du fichier.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'));

        // An account without a reference takes its position in the file: another account cannot claim it either.
        unset($accounts[0]['ref']);
        $accounts[1]['ref'] = 0;
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Compte « Livret » : référence illisible ou déjà prise', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'));
    }

    public function testALoanLinkedToAPropertyMissingFromTheFileIsRefused(): void
    {
        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->logIn(self::NEWCOMER);
        $accounts = [
            ['ref' => 1, 'name' => 'Prêt', 'type' => 'credit_immo_rp', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => [], 'linked_asset_ref' => 99, 'loan_mode' => 'prorata'],
        ];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Rien n\'a été importé. Compte « Prêt » : le bien lié à ce crédit manque dans le fichier.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'), 'pas de crédit importé sans son bien');
    }

    /** Regression: the reason of a refused import put the account's name in its message, which stayed in French. */
    public function testTheReasonOfARefusedImportIsTranslated(): void
    {
        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->logIn(self::NEWCOMER);
        $this->client->getCookieJar()->set(new Cookie(LocalePreference::COOKIE, 'en'));
        $accounts = [
            ['ref' => 1, 'name' => 'Livret', 'type' => 'livret_a', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []],
            ['ref' => 2, 'name' => 'Tirelire', 'type' => 'inconnu', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []],
        ];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Nothing was imported. Account “Tirelire”: unknown account type.', $this->flashes());

        $accounts[1] = 'illisible';
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Nothing was imported. Account no. 2 unreadable.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'));
    }

    public function testBudgetLinesSharingAReferenceAreRefused(): void
    {
        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->logIn(self::NEWCOMER);
        $budget = ['adults' => ['Flo'], 'children' => [], 'precaution_months' => 3, 'categories' => [
            ['name' => 'Logement', 'group' => 'needs', 'adult' => null, 'lines' => [
                ['ref' => 1, 'name' => 'Loyer', 'child_ref' => null, 'account_ref' => null],
                ['ref' => 1, 'name' => 'Charges', 'child_ref' => null, 'account_ref' => null],
            ]],
        ], 'months' => [['month' => '2025-02', 'incomes' => [], 'split_rule' => 'income', 'first_adult_share_millionths' => 1000000, 'amounts' => [['line_ref' => 1, 'amount_cents' => 80000]]]]];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => [], 'budget' => $budget], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Rien n\'a été importé. Budget du foyer illisible ou invalide.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM budget_households'));
    }

    public function testExportedTextCanNeverBeTakenForHtml(): void
    {
        self::createAccount('Livret <script>', 'livret_a');
        $this->logIn();

        $export = $this->export();

        self::assertStringNotContainsString('<script>', $this->body());
        self::assertStringContainsString('\\u003Cscript\\u003E', $this->body());
        $accounts = $export['accounts'];
        self::assertIsArray($accounts);
        self::assertIsArray($accounts[0] ?? null);
        self::assertSame('Livret <script>', $accounts[0]['name'] ?? null, 'même texte une fois lu');
    }

    public function testImportIsRefusedIntoAnAccountThatHasData(): void
    {
        self::createAccount('Déjà là', 'livret_a');
        $this->logIn();
        $this->import('{"format": "patrimeter", "version": 7, "accounts": []}');

        self::assertResponseRedirects('/donnees', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('compte encore vide', $this->flashes());
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM accounts'));
    }

    public function testAFaultyFileImportsNothing(): void
    {
        TestUsers::create(static::getContainer(), self::NEWCOMER);
        $this->logIn(self::NEWCOMER);
        $accounts = [
            ['ref' => 1, 'name' => 'Correct', 'type' => 'livret_a', 'opened_on' => '2025-01-01', 'statements' => [['month' => '2025-02', 'amount_cents' => 100]], 'shares' => []],
            ['ref' => 2, 'name' => 'Inconnu', 'type' => 'type_inexistant', 'opened_on' => '2025-01-01', 'statements' => [], 'shares' => []],
        ];
        $this->import(json_encode(['format' => 'patrimeter', 'version' => DataTransfer::VERSION, 'accounts' => $accounts], JSON_THROW_ON_ERROR));

        $this->client->followRedirect();
        self::assertStringContainsString('Rien n\'a été importé. Compte « Inconnu » : type de compte inconnu.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'), 'tout ou rien');

        foreach (['pas du JSON', '{"format": "autre", "version": 7, "accounts": []}', '{"format": "patrimeter", "version": 6, "accounts": []}'] as $content) {
            $this->import($content);
            $this->client->followRedirect();
            self::assertStringContainsString('pas un export de Patrimeter', $this->flashes());
        }
    }

    public function testExportNeedsARecentConfirmation(): void
    {
        $this->logIn();
        $this->submit('/donnees/export', [], '/donnees');

        self::assertResponseRedirects('/donnees', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('confirmez d\'abord votre identité', $this->flashes());
    }

    /**
     * Budget comparable from one export to the other: without the references, specific to each instance.
     *
     * @param array<mixed> $export
     *
     * @return array<mixed>
     */
    private static function comparableBudget(array $export): array
    {
        $budget = $export['budget'];
        self::assertIsArray($budget);
        $json = json_encode($budget, JSON_THROW_ON_ERROR);
        $decoded = json_decode((string) preg_replace('/"(ref|line_ref|child_ref|account_ref)":\d+/', '"$1":0', $json), true, 16, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /** @return array<mixed> */
    private function export(): array
    {
        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/donnees'], '/donnees');
        $this->submit('/donnees/export', [], '/donnees');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('attachment; filename=patrimeter-export-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $export = json_decode($this->body(), true, 16, JSON_THROW_ON_ERROR);
        self::assertIsArray($export);
        self::assertIsList($export['accounts']);

        return $export;
    }

    private function import(string $content): void
    {
        $file = tempnam(sys_get_temp_dir(), 'patrimeter-export');
        self::assertIsString($file);
        file_put_contents($file, $content);
        $this->client->request('POST', '/donnees/import', ['_csrf' => $this->csrfToken('/donnees')], ['fichier' => new UploadedFile($file, 'export.json', 'application/json', null, true)]);
    }

    /**
     * Export without what changes from one instance to the other: account identifiers (replaced by the names) and
     * date of the export.
     *
     * @param array<mixed> $export
     *
     * @return list<array<mixed>>
     */
    private static function comparable(array $export): array
    {
        self::assertIsList($export['accounts']);
        $names = [];
        foreach ($export['accounts'] as $account) {
            self::assertIsArray($account);
            $names[self::key($account['ref'] ?? null)] = $account['name'];
        }
        $accounts = [];
        foreach ($export['accounts'] as $account) {
            self::assertIsArray($account);
            $account['linked_asset_ref'] = $account['linked_asset_ref'] === null ? null : $names[self::key($account['linked_asset_ref'])];
            unset($account['ref']);
            $accounts[] = $account;
        }

        return $accounts;
    }

    private static function key(mixed $ref): string
    {
        self::assertIsInt($ref);

        return (string) $ref;
    }
}
