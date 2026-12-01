<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomePeriod;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\SimulationScenarioRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;

/**
 * Simulation page, on the household of the documentation: Camille earns €4,200 a month, Sam €1,600; needs €3,100,
 * wants €1,100, savings €1,600; €13,500 on a Livret A, €24,000 of euro funds, €31,000 on a PEA, a flat in Biarritz
 * and a house (main residence).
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
    }

    public function testTheReadyMadeScenariosShowHowLongTheHouseholdHolds(): void
    {
        self::household(self::owner());
        $crawler = $this->client->request('GET', '/simulation');

        self::assertResponseIsSuccessful();
        $cards = $crawler->filter('.sim-card');
        self::assertCount(3, $cards, 'three ready-made scenarios, about the main earner');
        self::assertStringContainsString('Revenu de Camille réduit de 40 % pendant un an', $cards->eq(0)->text());
        self::assertSame('true', $cards->eq(0)->attr('aria-current'), 'the first one is shown by default');
        self::assertStringContainsString('Critique', $cards->eq(2)->text());
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation couverte');
        self::assertSelectorExists('svg.sim-chart[role="img"][aria-label]');
        self::assertSelectorExists('.sim-table table tbody tr:nth-child(36)', 'the figures of the chart, month by month');
        self::assertSelectorTextContains('.notice', 'ce n\'est pas un conseil en investissement');
        self::assertSelectorExists('form[data-simulation-form][method="get"] input[type="range"][name="revenu"][aria-valuetext]');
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
        self::assertSelectorTextContains('.sim-plan', 'mettre en location ou en vente « Appartement à Biarritz »');
        self::assertSelectorTextContains('.sim-results', "la part de Sam passerait de 27,6\u{00A0}% à 100,0\u{00A0}%");
    }

    public function testTheResultsAloneFollowTheSettingsInTheAddress(): void
    {
        self::household(self::owner());
        $this->client->request('GET', '/simulation/resultat?scenario=baisse-un-an&' . http_build_query(self::NO_INCOME));

        self::assertResponseIsSuccessful();
        $body = $this->body();
        self::assertStringNotContainsString('<html', $body, 'the results only, for simulation.js');
        self::assertSelectorTextContains('#sim-outlook-title', 'Situation critique');
        self::assertSelectorExists('input[type="hidden"][form="scenario-save"][name="revenu"][value="0"]');
        self::assertSelectorExists('input[type="hidden"][form="scenario-save"][name="duree"][value="36"]');
    }

    public function testValuesOutOfRangeAreBroughtBackWithinRange(): void
    {
        self::household(self::owner());
        $this->client->request('GET', '/simulation/resultat?' . http_build_query(['duree' => '99', 'duree2' => '12', 'envies' => '300', 'adulte' => '7'] + self::NO_INCOME));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[form="scenario-save"][name="duree"][value="36"]');
        self::assertSelectorExists('input[form="scenario-save"][name="duree2"][value="0"]', 'nothing left for a second period');
        self::assertSelectorExists('input[form="scenario-save"][name="envies"][value="100"]');
        self::assertSelectorExists('input[form="scenario-save"][name="adulte"][value="1"]');
    }

    public function testASavedScenarioIsEncryptedListedAndChangedThenDeleted(): void
    {
        $owner = self::owner();
        self::household($owner);
        $this->submit('/simulation/scenarios', ['nom' => 'Arrêt de Camille'] + self::NO_INCOME, '/simulation');

        self::assertResponseRedirects();
        self::assertSame(Response::HTTP_SEE_OTHER, $this->client->getResponse()->getStatusCode());
        $id = self::queryInt('SELECT MAX(id) FROM simulation_scenarios WHERE user_id = ?', [$owner->value]);
        self::assertResponseRedirects('/simulation?scenario=' . $id);
        $ciphertext = self::service(\Doctrine\DBAL\Connection::class)->fetchOne('SELECT ciphertext FROM simulation_scenarios WHERE id = ?', [$id]);
        self::assertIsString($ciphertext);
        self::assertStringNotContainsString('Camille', $ciphertext, 'nothing in clear');

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Scénario « Arrêt de Camille » enregistré.');
        self::assertCount(4, $crawler->filter('.sim-card'));
        self::assertSelectorTextContains('.sim-card[aria-current="true"]', 'Arrêt de Camille');
        self::assertSelectorExists('input#sim-nom[value="Arrêt de Camille"]');
        self::assertSelectorExists('form[action="/simulation/scenarios/' . $id . '/supprimer"][data-confirm]');

        $this->submit('/simulation/scenarios/' . $id, ['nom' => 'Arrêt long'] + ['envies' => '30'] + self::NO_INCOME, '/simulation');
        self::assertResponseRedirects('/simulation?scenario=' . $id, Response::HTTP_SEE_OTHER);
        TestUsers::unlock(static::getContainer(), $owner);
        $saved = self::service(SimulationScenarioRepository::class)->find($owner, $id);
        self::assertNotNull($saved);
        self::assertSame(['Arrêt long', 30], [$saved->name, $saved->wantsCutPercent]);

        $this->submit('/simulation/scenarios/' . $id . '/supprimer', [], '/simulation');
        self::assertResponseRedirects('/simulation', Response::HTTP_SEE_OTHER);
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios WHERE user_id = ?', [$owner->value]));
    }

    public function testANameIsNeededToSaveAScenario(): void
    {
        self::household(self::owner());
        $this->submit('/simulation/scenarios', ['nom' => '  '] + self::NO_INCOME, '/simulation');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-nom', 'Donnez un nom au scénario');
        self::assertSelectorExists('input#sim-nom[aria-invalid="true"]');
        self::assertSelectorExists('details.sim-editor[open]', 'the settings stay open on the error');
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
        $this->submit('/simulation/scenarios', ['nom' => 'Un de trop'] + self::NO_INCOME, '/simulation');

        self::assertResponseRedirects('/simulation', Response::HTTP_SEE_OTHER);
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
        $this->submit('/simulation/scenarios/' . $id, ['nom' => 'Volé'] + self::NO_INCOME, '/simulation');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->submit('/simulation/scenarios/' . $id . '/supprimer', [], '/simulation');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM simulation_scenarios WHERE user_id = ?', [$neighbour->value]));
    }

    /** Budget of November 2026 for a couple, and the wealth of the documentation. */
    private static function household(UserId $owner): void
    {
        TestUsers::unlock(static::getContainer(), $owner);
        $budgets = self::service(BudgetRepository::class);
        $budgets->saveHousehold($owner, new Household([Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam']));
        $lines = [];
        foreach ([['Logement', BudgetGroup::Needs, 3_100_00], ['Loisirs', BudgetGroup::Wants, 1_100_00], ['Épargne', BudgetGroup::Savings, 1_600_00]] as [$name, $group, $cents]) {
            $lines[$budgets->createLine($owner, $budgets->createCategory($owner, $name, $group, null), $name)] = $cents;
        }
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-11'), [Household::FIRST_ADULT => 4_200_00, Household::SECOND_ADULT => 1_600_00], $lines));

        $statements = self::service(StatementRepository::class);
        foreach ([
            ['Livret A', 'livret_a', 13_500_00],
            ['Assurance-vie', 'fonds_euros', 24_000_00],
            ['PEA', 'pea', 31_000_00],
            ['Appartement à Biarritz', 'location_nue', 150_000_00],
            ['Maison', 'residence_principale', 180_000_00],
        ] as [$name, $type, $cents]) {
            $statements->save($owner, self::createAccount($name, $type, '2025-01-01', $owner), Month::fromString('2026-11'), $cents);
        }
    }
}
