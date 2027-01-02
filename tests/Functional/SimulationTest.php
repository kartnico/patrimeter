<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Simulation\IncomeSimulation;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomePeriod;
use Patrimeter\Domain\Simulation\ScenarioPreset;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\SimulationScenarioRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;

/**
 * Simulation page and monthly entry of the scenarios, on the household of the documentation: Camille earns €4,200 a
 * month, Sam €1,600; needs €3,100, wants €1,100, savings €1,600; €13,500 on a Livret A, €24,000 of euro funds, €31,000
 * on a PEA, a flat in Biarritz and a house (main residence).
 */
final class SimulationTest extends FunctionalTestCase
{
    /** Settings of a scenario as the form sends them: no income at all for Camille, savings paused. */
    private const array NO_INCOME = [
        'adulte' => '1', 'revenu' => '0', 'duree' => '36', 'revenu2' => '0', 'duree2' => '0', 'ensuite' => '0', 'epargne' => '1', 'envies' => '0',
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testWithoutABudgetThePageSaysWhereToStart(): void
    {
        $this->client->request('GET', '/simulation');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Simulation');
        self::assertSelectorExists('.empty-state a[href="/budget"]');
        self::assertSelectorNotExists('[data-simulation-form]');
        self::assertSelectorExists('.nav a[href="/simulation"][aria-current="page"]', 'an entry of the main navigation');

        $this->client->request('GET', '/saisie/scenarios');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.empty-state a[href="/budget"]');
        self::assertSelectorNotExists('a[href="/saisie/scenarios/nouveau"]');
        $this->client->request('GET', '/saisie/scenarios/nouveau');
        self::assertResponseRedirects('/saisie/scenarios');
    }

    /** The page only reads: the cards, the results of the one chosen on the whole width, and where to manage them. */
    public function testTheReadyMadeScenariosShowHowLongTheHouseholdHolds(): void
    {
        self::household(self::owner());
        $crawler = $this->client->request('GET', '/simulation');

        self::assertResponseIsSuccessful();
        $cards = $crawler->filter('.sim-card');
        self::assertCount(3, $cards, 'three ready-made scenarios, about the main earner');
        self::assertStringContainsString("Revenu de Camille réduit de 40\u{A0}% pendant un an", $cards->eq(0)->text());
        self::assertSame('true', $cards->eq(0)->attr('aria-current'), 'the first one is shown by default');
        self::assertStringContainsString('Critique', $cards->eq(2)->text());
        // The strip of a card: a neutral track, and in red only the months nothing covers (no shades of the reserves).
        self::assertCount(0, $cards->eq(0)->filter('.sim-strip .sim-gap'), 'a covered scenario has no red month');
        self::assertGreaterThan(0, $cards->eq(2)->filter('.sim-strip .sim-gap')->count(), 'the critical one shows its uncovered months');
        self::assertCount(3, $crawler->filter('.sim-strip .sim-track'));
        self::assertCount(0, $crawler->filter('.sim-strip rect:not(.sim-track):not(.sim-gap):not(.sim-tick)'));
        // Time markers: a notch at the end of the first and second years, the three years written under the strip.
        self::assertCount(2, $cards->eq(0)->filter('.sim-strip .sim-tick'));
        self::assertSame(['1 an', '2 ans', '3 ans'], $cards->eq(0)->filter('.sim-years span')->each(static fn($year): string => $year->text()));
        self::assertSelectorTextContains('.sim-selected-title', "Revenu de Camille réduit de 40\u{A0}% pendant un an");
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation couverte');
        self::assertSelectorExists('svg.sim-chart.is-wide[role="img"][aria-label]');
        self::assertSame('0 0 360 240', $crawler->filter('svg.sim-chart.is-narrow[role="img"][aria-label]')->attr('viewBox'), 'readable on a phone');
        self::assertSelectorExists('.sim-table table tbody tr:nth-child(36)', 'the figures of the chart, month by month');
        self::assertSelectorTextContains('.notice', 'ce n\'est pas un conseil en investissement');
        self::assertSelectorTextContains('.sim-scenarios-head a[href="/saisie/scenarios"]', 'Gérer les scénarios');
        self::assertSelectorNotExists('[data-simulation-form], input[type="range"]', 'no settings on this page: they are in the monthly entry');
        self::assertSelectorNotExists('.sim-layout');
    }

    /** Monthly entry > Scenarios: a tab beside the goals, the user's scenarios and the ready-made ones to start from. */
    public function testTheScenariosAreManagedInTheMonthlyEntry(): void
    {
        self::household(self::owner());
        $crawler = $this->client->request('GET', '/saisie/scenarios');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.nav a[href="/saisie"][aria-current="true"]', 'a part of the monthly entry');
        self::assertSame(['Patrimoine', 'Budget', 'Objectifs', 'Scénarios'], $crawler->filter('.entry-parts a')->each(static fn($tab): string => trim($tab->text())));
        self::assertSelectorExists('.entry-parts a[href="/saisie/scenarios"][aria-current="page"]');
        self::assertSelectorTextContains('.empty-state', 'Pas encore de scénario à vous');
        self::assertSelectorExists('.page-head a[href="/saisie/scenarios/choix"]');
        self::assertSame(
            ['/saisie/scenarios/nouveau?modele=baisse-un-an', '/saisie/scenarios/nouveau?modele=perte-emploi', '/saisie/scenarios/nouveau?modele=plus-de-revenu'],
            $crawler->filter('.scenario-model-list a')->each(static fn($link): ?string => $link->attr('href')),
        );

        // The editor: the settings, sent by POST only, with the results beside them.
        $crawler = $this->client->request('GET', '/saisie/scenarios/nouveau?modele=plus-de-revenu');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Nouveau scénario');
        self::assertSame('0', $crawler->filter('input[name="revenu"]')->attr('value'), 'the settings of the model chosen');
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation critique');
        self::assertSelectorExists('form[data-simulation-form][method="post"][action="/saisie/scenarios/apercu"] input[name="_csrf"]');
        self::assertSelectorExists('form[data-simulation-form] input[name="scenario"][value="nouveau"]');
        self::assertSelectorExists('form[data-simulation-form] input[type="range"][name="revenu"][aria-valuetext]');
        self::assertSelectorExists('form[data-simulation-form] button[data-simulation-save][formaction="/saisie/scenarios/nouveau"]');
        self::assertSelectorNotExists('details.sim-editor', 'the settings are the page itself');
    }

    /**
     * Regression (3.10.0): the income sliders went by steps of €50, and a slider rounds its value to its step. The
     * ready-made amounts (60 % of an income) became others as soon as a setting moved or the scenario was saved.
     */
    public function testTheSlidersKeepAnyAmountInWholeEuros(): void
    {
        self::household(self::owner());
        $crawler = $this->client->request('GET', '/saisie/scenarios/nouveau');

        $amounts = $crawler->filter('input[type="range"]')->each(static fn($slider): array => [$slider->attr('name'), $slider->attr('step')]);
        self::assertSame([['revenu', '1'], ['duree', '1'], ['duree2', '1'], ['revenu2', '1'], ['ensuite', '1'], ['envies', '1']], $amounts);
    }

    /**
     * Regression (3.10.0): the preset's amounts, rounded by the form and its sliders, were not those saved. A ready-made
     * scenario saved with nothing but a name keeps every amount, so every month of its projection.
     */
    public function testAReadyMadeScenarioSavedWithANameKeepsItsAmountsAndItsProjection(): void
    {
        $owner = self::owner();
        // €4,143.37: 60 % is €2,486.02, an amount no step of €50 nor a truncation to the euro keeps.
        self::household($owner, camille: 4_143_37);
        $before = $this->client->request('GET', '/simulation?scenario=baisse-un-an')->filter('.sim-table tbody')->text();
        $crawler = $this->client->request('GET', '/saisie/scenarios/nouveau?modele=baisse-un-an');
        $fields = $crawler->filter('form[data-simulation-form]')->form()->getValues();
        self::assertSame(['2486', '4143'], [$fields['revenu'] ?? null, $fields['ensuite'] ?? null]);

        $this->client->request('POST', '/saisie/scenarios/nouveau', ['nom' => 'Baisse de Camille'] + $fields);
        self::assertResponseRedirects('/saisie/scenarios', Response::HTTP_SEE_OTHER);
        $id = self::queryInt('SELECT MAX(id) FROM simulation_scenarios WHERE user_id = ?', [$owner->value]);
        $reopened = $this->client->request('GET', '/simulation?scenario=' . $id);

        self::assertSame($before, $reopened->filter('.sim-table tbody')->text(), 'the 36 months of the projection');
        TestUsers::unlock(static::getContainer(), $owner);
        $saved = self::service(SimulationScenarioRepository::class)->find($owner, $id);
        self::assertNotNull($saved);
        self::assertSame([2_486_00, 12, 4_143_00], [$saved->firstPeriod()->monthlyCents, $saved->firstPeriod()->months, $saved->afterCents]);
        // To the cent: the table shows whole euros, the preset and the saved scenario are the same.
        $situation = self::service(IncomeSimulation::class)->situation($owner);
        self::assertNotNull($situation);
        self::assertTrue(ScenarioPreset::ReducedYear->scenario($situation)->sameSettingsAs($saved));
    }

    public function testWithoutAnyIncomeTheMainResidenceComesLast(): void
    {
        self::household(self::owner());
        $crawler = $this->client->request('GET', '/simulation?scenario=plus-de-revenu');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation critique');
        $levers = $crawler->filter('.sim-lever')->each(static fn($lever): string => $lever->text());
        self::assertStringContainsString('Épargne de précaution', $levers[1]);
        self::assertStringContainsString('« Appartement à Biarritz »', $levers[4]);
        self::assertStringContainsString('« Maison »', $levers[5]);
        self::assertStringContainsString('Non retenue', $levers[5]);
        self::assertSelectorTextContains('.sim-plan', 'louer ou vendre « Appartement à Biarritz »');
        self::assertSelectorTextContains('.sim-outlook', 'le plan montre ce que l\'immobilier permettrait');
        self::assertSelectorTextContains('.sim-results', "la part de Sam passerait de 27,6\u{00A0}% à 100,0\u{00A0}%");
    }

    /** Regression (3.10.0): the summary said a property would have to be let out or sold, to a household without any. */
    public function testAHouseholdWithoutPropertyIsNotToldToSellOne(): void
    {
        self::household(self::owner(), properties: false);
        $this->client->request('GET', '/simulation?scenario=plus-de-revenu');

        self::assertSelectorTextContains('#sim-outlook-title', 'Situation critique');
        self::assertSelectorTextContains('.sim-outlook', 'le plan chiffre ce qui resterait à trouver');
        self::assertSelectorTextNotContains('.sim-outlook', 'immobilier');
        self::assertSelectorTextContains('.sim-plan', 'Même ainsi, il manquerait');
    }

    public function testTheResultsAloneFollowTheSettingsSent(): void
    {
        self::household(self::owner());
        $this->submit('/saisie/scenarios/resultat', ['scenario' => 'nouveau'] + self::NO_INCOME, '/saisie/scenarios/nouveau');

        self::assertResponseIsSuccessful();
        $body = $this->body();
        self::assertStringNotContainsString('<html', $body, 'the results only, for simulation.js');
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation critique');
        self::assertSelectorNotExists('input', 'the fields stay those of the page');
    }

    /** Regression (3.10.0): the settings, amounts derived from the incomes, travelled in the address (access logs, history). */
    public function testNoAmountTravelsInAnAddress(): void
    {
        self::household(self::owner());
        $this->client->request('GET', '/saisie/scenarios/resultat?' . http_build_query(self::NO_INCOME));
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED, 'the results only by POST');
        $this->client->request('GET', '/saisie/scenarios/apercu?' . http_build_query(self::NO_INCOME));
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED, 'the editor computed only by POST');

        // An address of 3.10.0 with settings opens the scenario it names, as it is saved.
        $this->client->request('GET', '/simulation?scenario=baisse-un-an&' . http_build_query(self::NO_INCOME));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation couverte');
        $crawler = $this->client->request('GET', '/saisie/scenarios/nouveau?' . http_build_query(self::NO_INCOME));
        self::assertSame('2520', $crawler->filter('input[name="revenu"]')->attr('value'), 'the settings of the address are not read');
    }

    /** Without JavaScript, Simulate sends the form by POST: the editor computed for its settings, the name kept. */
    public function testSimulatingWithoutJavaScriptKeepsTheSettingsAndTheName(): void
    {
        self::household(self::owner());
        $this->submit('/saisie/scenarios/apercu', ['scenario' => 'nouveau', 'nom' => 'Mon essai'] + self::NO_INCOME, '/saisie/scenarios/nouveau');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation critique');
        self::assertSelectorExists('input[name="scenario"][value="nouveau"]');
        self::assertSelectorExists('input#sim-nom[value="Mon essai"]');
        self::assertSelectorNotExists('#err-nom', 'no error before a save');
    }

    public function testValuesOutOfRangeAreBroughtBackWithinRange(): void
    {
        self::household(self::owner());
        $this->submit('/saisie/scenarios/apercu', ['duree' => '99', 'duree2' => '12', 'envies' => '300', 'adulte' => '7'] + self::NO_INCOME, '/saisie/scenarios/nouveau');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="duree"][value="36"]');
        self::assertSelectorExists('input[name="duree2"][value="0"]', 'nothing left for a second period');
        self::assertSelectorExists('input[name="envies"][value="100"]');
        self::assertSelectorExists('input[name="adulte"][value="1"][checked]');
    }

    /**
     * Regression (3.10.0): another adult chosen, the results changed but not the bounds of the sliders nor the first
     * name of the settings. The editor is now computed again for that adult, with the amounts already chosen.
     */
    public function testAnotherAdultGetsTheBoundsAndTheNameOfTheSettings(): void
    {
        self::household(self::owner());
        $this->submit('/saisie/scenarios/apercu', ['scenario' => 'nouveau', 'adulte' => '2', 'revenu' => '4000', 'duree' => '12', 'ensuite' => '1600', 'epargne' => '1', 'envies' => '0'], '/saisie/scenarios/nouveau');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="adulte"][value="2"][checked]');
        self::assertSelectorExists('input[name="revenu"][value="4000"][max="4000"]', 'Sam earns €1,600: the bound follows the amount chosen');
        self::assertSelectorTextContains('.sim-form', 'Le revenu de Sam après ces périodes');
    }

    public function testASavedScenarioIsEncryptedListedAndChangedThenDeleted(): void
    {
        $owner = self::owner();
        self::household($owner);
        $this->submit('/saisie/scenarios/nouveau', ['nom' => 'Arrêt de Camille'] + self::NO_INCOME, '/saisie/scenarios/nouveau');

        self::assertResponseRedirects('/saisie/scenarios', Response::HTTP_SEE_OTHER);
        $id = self::queryInt('SELECT MAX(id) FROM simulation_scenarios WHERE user_id = ?', [$owner->value]);
        $ciphertext = self::service(\Doctrine\DBAL\Connection::class)->fetchOne('SELECT ciphertext FROM simulation_scenarios WHERE id = ?', [$id]);
        self::assertIsString($ciphertext);
        self::assertStringNotContainsString('Camille', $ciphertext, 'nothing in clear');

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Scénario « Arrêt de Camille » enregistré.');
        self::assertSelectorTextContains('.scenario-list a[href="/saisie/scenarios/' . $id . '"]', 'Arrêt de Camille');
        self::assertSelectorTextContains('.scenario-list .sim-chip', 'Critique');
        $crawler = $this->client->request('GET', '/simulation?scenario=' . $id);
        self::assertCount(4, $crawler->filter('.sim-card'));
        self::assertSelectorTextContains('.sim-card[aria-current="true"]', 'Arrêt de Camille');

        $this->client->request('GET', '/saisie/scenarios/' . $id);
        self::assertSelectorTextContains('h1', 'Arrêt de Camille');
        self::assertSelectorExists('input#sim-nom[value="Arrêt de Camille"]');
        self::assertSelectorExists('input[name="scenario"][value="' . $id . '"]');
        self::assertSelectorExists('form[action="/saisie/scenarios/' . $id . '/supprimer"][data-confirm]');

        $this->submit('/saisie/scenarios/' . $id, ['nom' => 'Arrêt long'] + ['envies' => '30'] + self::NO_INCOME, '/saisie/scenarios/' . $id);
        self::assertResponseRedirects('/saisie/scenarios', Response::HTTP_SEE_OTHER);
        TestUsers::unlock(static::getContainer(), $owner);
        $saved = self::service(SimulationScenarioRepository::class)->find($owner, $id);
        self::assertNotNull($saved);
        self::assertSame(['Arrêt long', 30], [$saved->name, $saved->wantsCutPercent]);

        $this->submit('/saisie/scenarios/' . $id . '/supprimer', [], '/saisie/scenarios/' . $id);
        self::assertResponseRedirects('/saisie/scenarios', Response::HTTP_SEE_OTHER);
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios WHERE user_id = ?', [$owner->value]));
    }

    public function testANameIsNeededToSaveAScenario(): void
    {
        self::household(self::owner());
        $this->submit('/saisie/scenarios/nouveau', ['nom' => '  '] + self::NO_INCOME, '/saisie/scenarios/nouveau');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-nom', 'Donnez un nom au scénario');
        self::assertSelectorExists('input#sim-nom[aria-invalid="true"]');
        self::assertSelectorExists('input[name="revenu"][value="0"]', 'the settings sent stay as they were');
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios'));
    }

    public function testTenScenariosAtMost(): void
    {
        $owner = self::owner();
        self::household($owner);
        $repository = self::service(SimulationScenarioRepository::class);
        for ($i = 1; $i <= SimulationScenarioRepository::MAX_SCENARIOS; ++$i) {
            $repository->create($owner, new IncomeLossScenario(0, "Scénario $i", Household::FIRST_ADULT, [new IncomePeriod(0, 6)], 4_200_00, true, 0));
        }
        $this->client->request('GET', '/saisie/scenarios');
        self::assertSelectorTextContains('.flash', 'Vous avez atteint le maximum de 10 scénarios.');
        self::assertSelectorNotExists('a[href^="/saisie/scenarios/nouveau"]');
        $this->client->request('GET', '/saisie/scenarios/nouveau');
        self::assertResponseRedirects('/saisie/scenarios');

        $this->submit('/saisie/scenarios/nouveau', ['nom' => 'Un de trop'] + self::NO_INCOME, '/saisie/scenarios');
        self::assertResponseRedirects('/saisie/scenarios', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('Vous avez déjà 10 scénarios', $this->flashes());
        self::assertSame(10, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios WHERE user_id = ?', [$owner->value]));
    }

    public function testTheScenarioOfAnotherUserIsNotFound(): void
    {
        self::household(self::owner());
        $neighbour = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        TestUsers::unlock(static::getContainer(), $neighbour);
        $id = self::service(SimulationScenarioRepository::class)->create($neighbour, new IncomeLossScenario(0, 'Du voisin', Household::FIRST_ADULT, [new IncomePeriod(0, 6)], 0, true, 0));
        TestUsers::unlock(static::getContainer(), self::owner());

        $this->client->request('GET', '/simulation?scenario=' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->client->request('GET', '/saisie/scenarios/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->submit('/saisie/scenarios/' . $id, ['nom' => 'Volé'] + self::NO_INCOME, '/saisie/scenarios');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->submit('/saisie/scenarios/apercu', ['scenario' => (string) $id] + self::NO_INCOME, '/saisie/scenarios');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->submit('/saisie/scenarios/' . $id . '/supprimer', [], '/saisie/scenarios');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios WHERE user_id = ?', [$neighbour->value]));
    }

    /** Budget of November 2026 for a couple, and the wealth of the documentation (its properties, unless told not to). */
    private static function household(UserId $owner, int $camille = 4_200_00, bool $properties = true): void
    {
        TestUsers::unlock(static::getContainer(), $owner);
        $budgets = self::service(BudgetRepository::class);
        $budgets->saveHousehold($owner, new Household([Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam']));
        $lines = [];
        foreach ([['Logement', BudgetGroup::Needs, 3_100_00], ['Loisirs', BudgetGroup::Wants, 1_100_00], ['Épargne', BudgetGroup::Savings, 1_600_00]] as [$name, $group, $cents]) {
            $lines[$budgets->createLine($owner, $budgets->createCategory($owner, $name, $group, null), $name)] = $cents;
        }
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-11'), [Household::FIRST_ADULT => $camille, Household::SECOND_ADULT => 1_600_00], $lines));

        $statements = self::service(StatementRepository::class);
        $accounts = [['Livret A', 'livret_a', 13_500_00], ['Assurance-vie', 'fonds_euros', 24_000_00], ['PEA', 'pea', 31_000_00]];
        if ($properties) {
            array_push($accounts, ['Appartement à Biarritz', 'location_nue', 150_000_00], ['Maison', 'residence_principale', 180_000_00]);
        }
        foreach ($accounts as [$name, $type, $cents]) {
            $statements->save($owner, self::createAccount($name, $type, '2025-01-01', $owner), Month::fromString('2026-11'), $cents);
        }
    }
}
