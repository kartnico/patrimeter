<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Simulation › Crédit, on the household of the documentation: Camille earns €4,200 a month, Sam €1,600; needs €3,100,
 * wants €1,100, savings €1,600; €13,500 on a Livret A.
 */
final class CreditSimulationTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testWithoutABudgetThePageSaysWhereToStart(): void
    {
        $this->client->request('GET', '/simulation/credit');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty-state', 'Et si vous empruntiez ?');
        self::assertSelectorExists('.empty-state a[href="/budget"]');
        self::assertSelectorTextSame('.segmented a[aria-current="true"]', 'Crédit');
    }

    /** The examples follow the household's income; the house is shown first, with its cost and its room in the budget. */
    public function testTheExamplesAreSizedOnTheHouseholdsIncome(): void
    {
        $this->household();
        $crawler = $this->client->request('GET', '/simulation/credit');

        self::assertResponseIsSuccessful();
        self::assertSame(['Coup dur', 'Long terme', 'Crédit'], $crawler->filter('.segmented a')->each(static fn($tab): string => $tab->text()));
        $cards = $crawler->filter('.sim-card');
        self::assertCount(3, $cards);
        self::assertStringContainsString('Maison', $cards->eq(0)->text());
        self::assertStringContainsString("300\u{202F}000\u{A0}€ sur 20 ans · 1\u{202F}740\u{A0}€ par mois", $cards->eq(0)->text());
        self::assertStringContainsString('Tendue', $cards->eq(0)->text());
        self::assertSame('true', $cards->eq(0)->attr('aria-current'));
        self::assertStringContainsString("34\u{202F}500\u{A0}€ sur 5 ans", $cards->eq(1)->text());
        self::assertStringContainsString('Couverte', $cards->eq(1)->text());
        self::assertStringContainsString("2\u{202F}900\u{A0}€ sur 2 ans", $cards->eq(2)->text());

        self::assertSelectorTextSame('#credit-form-title', 'Exemple : Maison');
        self::assertSame(['300000', '', '240', '3,5', '0', ''], $crawler->filter('#credit input[type="text"]')->each(static fn($input): string => (string) $input->attr('value')), 'price, no down payment, duration, rate, keeps its price, no name');
        self::assertSelectorTextSame('#credit-borrowed', "300\u{202F}000\u{A0}€");
        self::assertSelectorTextContains('#credit-outlook-title', 'Situation tendue');
        self::assertSelectorTextContains('.sim-outlook p', "prendrait toute votre épargne du mois et 140\u{A0}€ sur vos envies");
        self::assertSelectorTextContains('.sim-figures', "117\u{202F}569\u{A0}€", 'the interest over the 20 years');
        self::assertSelectorTextContains('.sim-figures', "30\u{A0}%");
        self::assertSelectorNotExists('.sim-results > .notice:not(:last-child)', 'no note at 30 % of the income');
        // The net worth while the credit runs, from €13,500 today: the house keeps its price and the loan is repaid;
        // the payments saved instead would also have paid the interest. The chart (credit.js) takes the figures of the
        // table: before the purchase, at the purchase, then at the end of each of the 20 years.
        $chart = $crawler->filter('section.sim-chart-card[data-highlight]');
        $canvas = $chart->filter('canvas[data-credit-chart]');
        self::assertSame("Patrimoine net à la dernière mensualité : 313\u{202F}500\u{A0}€ avec l'achat, 431\u{202F}069\u{A0}€ sans l'achat en épargnant les mensualités. L'objet vaudrait alors 300\u{202F}000\u{A0}€.", $canvas->attr('aria-label'));
        $data = self::chartData($canvas);
        self::assertSame(['Avant', 'Achat', '1 an', '2 ans'], array_slice($data['labels'], 0, 4));
        self::assertSame(['Avant l\'achat', 'À l\'achat', 'Après 1 an'], array_slice($data['titles'], 0, 3));
        self::assertSame([13_500_00, 13_500_00], array_slice($data['wealth'], 0, 2), 'bought at its price, borrowed in full: unchanged');
        self::assertSame([null, 300_000_00], array_slice($data['owed'], 0, 2));
        self::assertSame(['Ce que l\'achat vous coûte', 'Ce que l\'achat vous rapporte'], [$data['names']['cost'], $data['names']['gain']]);
        self::assertSame(['wealth', 'without', 'owed', 'value'], $chart->filter('button.chart-key[aria-pressed="false"]')->each(static fn($key): string => (string) $key->attr('data-part')));
        self::assertCount(22, $chart->filter('.sim-table tbody tr'), 'before, at the purchase, then each of the 20 years');
        self::assertSame(["Avant l'achat", '—', '—', "13\u{202F}500\u{A0}€", "13\u{202F}500\u{A0}€"], $chart->filter('.sim-table tbody tr')->first()->filter('th, td')->each(static fn($cell): string => $cell->text()));
        self::assertSame(["À l'achat", "300\u{202F}000\u{A0}€", "300\u{202F}000\u{A0}€", "13\u{202F}500\u{A0}€", "13\u{202F}500\u{A0}€"], $chart->filter('.sim-table tbody tr')->eq(1)->filter('th, td')->each(static fn($cell): string => $cell->text()));
        self::assertSame('Après 20 ans', $chart->filter('.sim-table tbody tr')->last()->filter('th')->text());
        self::assertSelectorExists('script[src*="chart.umd"] + script[src*="credit"]');
        self::assertSelectorNotExists('.sim-results .notice:not(:last-child)', 'no note: no down payment');
        self::assertSelectorTextContains('.sim-results > .notice:last-child', 'ce n\'est pas un conseil en investissement');

        $crawler = $this->client->request('GET', '/simulation/credit?exemple=voiture');
        self::assertSame('true', $crawler->filter('.sim-card')->eq(1)->attr('aria-current'));
        self::assertSelectorTextContains('#credit-outlook-title', 'Situation couverte');
        self::assertSelectorTextContains('.sim-outlook p', "tiendrait en épargnant 667\u{A0}€ de moins chaque mois");
        self::assertInputValueSame('valeur', '-15');

        // Appliances keep no value: the chart draws no value, and says the thing counts for nothing.
        $crawler = $this->client->request('GET', '/simulation/credit?exemple=electromenager');
        $data = self::chartData($crawler->filter('canvas[data-credit-chart]'));
        self::assertNull($data['value']);
        self::assertSame(['Avant', 'Achat', '1 an', '2 ans'], $data['labels']);
        self::assertSelectorTextContains('.sim-chart-card', 'Sans évolution de sa valeur, l\'objet ne compte pas dans votre patrimoine.');
        self::assertCount(4, $crawler->filter('.sim-table thead th'), 'no column for the value');
    }

    /** The user's own purchase travels in the body of a POST and is computed without being saved. */
    public function testTheUserComputesTheirOwnLoan(): void
    {
        $this->household();
        $crawler = $this->client->request('GET', '/simulation/credit');
        $this->client->submit($crawler->filter('#credit form')->form(['prix' => '520 000', 'apport' => '20 000', 'duree' => '240', 'taux' => '3,5', 'valeur' => '']));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#credit-form-title', 'Votre crédit');
        self::assertSelectorNotExists('.sim-card[aria-current]');
        self::assertSelectorTextContains('#credit-outlook-title', 'Situation critique');
        self::assertSelectorTextContains('.sim-outlook p', "il manquerait 200\u{A0}€ chaque mois");
        self::assertSelectorTextContains('.sim-results', "Au-delà de 35\u{A0}% des revenus");
        self::assertSelectorTextContains('.sim-results table', 'Manque chaque mois');
        self::assertSame(['Besoins', 'Envies', 'Épargne', 'Disponible', 'Mensualité du crédit', 'Manque chaque mois'], $this->client->getCrawler()->filter('#credit-budget-title + .table-scroll tbody th')->each(static fn($row): string => $row->text()));
        self::assertInputValueSame('prix', '520 000');
        self::assertSelectorTextSame('#credit-borrowed', "500\u{202F}000\u{A0}€", 'the price less the down payment');
        self::assertSelectorTextContains('.sim-results', "L'apport dépasse votre épargne et vos placements (13\u{202F}500\u{A0}€).");
    }

    public function testAWrongFieldIsPointedOut(): void
    {
        $this->household();
        $crawler = $this->client->request('GET', '/simulation/credit');
        $this->client->submit($crawler->filter('#credit form')->form(['prix' => '50', 'apport' => '', 'duree' => '400', 'taux' => 'beaucoup', 'valeur' => '-80']));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-prix', "Indiquez un prix entre 100\u{A0}€ et 5\u{202F}000\u{202F}000\u{A0}€.");
        self::assertSelectorTextContains('#err-duree', 'Indiquez une durée de 1 à 360 mois.');
        self::assertSelectorTextContains('#err-taux', "Indiquez un taux de 0 à 20\u{A0}%.");
        self::assertSelectorTextContains('#err-valeur', "Indiquez une évolution de -50 à +20\u{A0}% par an, ou laissez le champ vide.");
        self::assertSelectorExists('#credit-price[aria-invalid="true"][aria-describedby="err-prix"]');
        self::assertInputValueSame('taux', 'beaucoup');
        self::assertSelectorNotExists('#resultats');

        $this->client->submit($this->client->getCrawler()->filter('#credit form')->form(['prix' => '1 000', 'apport' => '950', 'duree' => '12', 'taux' => '5', 'valeur' => '']));
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-apport', "L'apport doit laisser au moins 100\u{A0}€ à emprunter.");
        self::assertSelectorTextSame('#credit-borrowed', "50\u{A0}€");
    }

    private function household(): void
    {
        $owner = self::owner();
        TestUsers::unlock(static::getContainer(), $owner);
        $budgets = self::service(BudgetRepository::class);
        $budgets->saveHousehold($owner, new Household([Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam']));
        $lines = [];
        foreach ([['Logement', BudgetGroup::Needs, 3_100_00], ['Loisirs', BudgetGroup::Wants, 1_100_00], ['Épargne', BudgetGroup::Savings, 1_600_00]] as [$name, $group, $cents]) {
            $lines[$budgets->createLine($owner, $budgets->createCategory($owner, $name, $group, null), $name)] = $cents;
        }
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-11'), [Household::FIRST_ADULT => 4_200_00, Household::SECOND_ADULT => 1_600_00], $lines));
        self::service(StatementRepository::class)->save($owner, self::createAccount('Livret A', 'livret_a', '2025-01-01', $owner), Month::fromString('2026-11'), 13_500_00);
    }

    /**
     * Data of the credit chart, given to credit.js.
     *
     * @return array{labels: list<string>, titles: list<string>, wealth: list<int>, without: list<int>, owed: list<?int>, value: ?list<?int>, names: array<string, string>}
     */
    private static function chartData(Crawler $canvas): array
    {
        /** @var array{labels: list<string>, titles: list<string>, wealth: list<int>, without: list<int>, owed: list<?int>, value: ?list<?int>, names: array<string, string>} */
        return json_decode((string) $canvas->attr('data-credit-chart'), true, flags: JSON_THROW_ON_ERROR);
    }
}
