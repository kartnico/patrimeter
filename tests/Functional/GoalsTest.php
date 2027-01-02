<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\SavingsGoalRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Savings goals: creation with its starting point, validation, change, deletion, Goals page, and goals whose status
 * changes with the monthly entry. Clock frozen in November 2026.
 */
final class GoalsTest extends FunctionalTestCase
{
    private int $livret;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->livret = self::createAccount('Livret A', 'livret_a', '2025-01-01');
        $statements = self::service(StatementRepository::class);
        foreach (Month::range(Month::fromString('2026-05'), Month::fromString('2026-11')) as $index => $month) {
            $statements->save(self::owner(), $this->livret, $month, 600_000 + $index * 10_000);
        }
        $this->logIn();
    }

    public function testAGoalIsCreatedFromThisMonthsValue(): void
    {
        $crawler = $this->client->request('GET', '/objectifs');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Pas encore d\'objectif', $crawler->filter('.empty-state')->text());
        self::assertSelectorExists('nav.nav a[aria-current][href="/objectifs"]', 'Goals in the main navigation');
        $crawler = $this->client->request('GET', '/saisie/objectifs');
        self::assertSelectorExists('nav.nav a[aria-current][href="/saisie"]', 'the entry of the goals belongs to the monthly entry');
        self::assertSelectorExists('nav.entry-parts a[aria-current][href="/saisie/objectifs"]');
        self::assertCount(1, $crawler->filter('a[href="/saisie/objectifs/nouveau"]'));

        $this->submit('/saisie/objectifs/nouveau', ['name' => 'Précaution', 'target' => '12 000', 'target_month' => '2027-11', 'scope' => 'level', 'level' => 'precaution'], '/saisie/objectifs/nouveau');
        self::assertResponseRedirects('/saisie/objectifs', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Objectif « Précaution » créé', $this->flashes());
        self::assertStringContainsString('Précaution', $crawler->filter('table.goal-list')->text());

        $goal = $this->client->request('GET', '/objectifs')->filter('section.goal');
        self::assertStringContainsString('Trop tôt pour juger', $goal->filter('.goal-status')->text());
        self::assertSame('55 % atteint', self::plain($goal->filter('.goal-gauge')->text()));
        self::assertCount(1, $goal->filter('.goal-gauge svg.goal-ring .goal-ring-reached'), 'its ring around the figure');
        self::assertSame('Mettez de côté 450 € par mois pour tenir la date. Le rythme se mesurera à partir du mois prochain.', self::plain($goal->filter('.goal-advice')->text()));
        // Its flow, for a computer and for a phone: no pace yet, nothing is on its way.
        self::assertCount(2, $goal->filter('figure.goal-flow svg.sankey'));
        self::assertSame(
            'Objectif Précaution. Livret A : 6 600 € ; Déjà épargné : 6 600 € · 55 % ; Il manque : 5 400 € · 45 % ; Objectif · 12 000 € : nov. 2027.',
            self::plain((string) $goal->filter('svg.is-narrow')->attr('aria-label')),
        );
        self::assertSame([
            'Point de départ : 6 600,00 € novembre 2026',
            'Montant actuel : 6 600,00 € Mesuré sur le niveau Épargne de précaution Livret A : 6 600 € 55 % de la cible ; la trajectoire prévue en donne 55 % ce mois-ci',
            'Cible : 12 000,00 € novembre 2027',
            'Effort nécessaire : 450,00 € / mois',
            'Rythme constaté : à mesurer à partir du mois prochain',
        ], self::figures($goal));
    }

    public function testAGoalStartsFromAChosenPastMonth(): void
    {
        $crawler = $this->client->request('GET', '/saisie/objectifs/nouveau');
        self::assertSame('2026-11', $crawler->filter('#start_month')->attr('value'), 'this month by default');
        self::assertSame(['amount', 'level'], [$crawler->filter('select#kind option[selected]')->attr('value'), $crawler->filter('select#scope option[selected]')->attr('value')], 'two lists');
        self::assertSame('kind', $crawler->filter('[data-goal-when][data-goal-value="amount"]')->attr('data-goal-when'), 'fields shown according to the lists');

        $this->submit('/saisie/objectifs/nouveau', ['name' => 'X', 'target' => '10 000', 'start_month' => '2026-12', 'target_month' => '2027-11', 'scope' => 'net', 'level' => ''], '/saisie/objectifs/nouveau');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#err-start_month');
        $this->submit('/saisie/objectifs/nouveau', ['name' => 'X', 'target' => '10 000', 'start_month' => '2026-07', 'target_month' => '2026-07', 'scope' => 'net', 'level' => ''], '/saisie/objectifs/nouveau');
        self::assertSelectorExists('#err-target_month', 'the target comes after the start');

        $this->submit('/saisie/objectifs/nouveau', ['name' => 'Depuis juillet', 'target' => '10 000', 'start_month' => '2026-07', 'target_month' => '2027-11', 'scope' => 'net', 'level' => ''], '/saisie/objectifs/nouveau');
        self::assertResponseRedirects('/saisie/objectifs', Response::HTTP_SEE_OTHER);
        $goals = self::service(SavingsGoalRepository::class)->all(self::owner());
        self::assertSame(['2026-07', 620_000], [$goals[0]->startMonth->toString(), $goals[0]->startCents]);
    }

    public function testInvalidFieldsAreExplained(): void
    {
        $this->submit('/saisie/objectifs/nouveau', ['name' => '', 'target' => '-5', 'target_month' => '2026-11', 'scope' => 'accounts', 'level' => '', 'accounts' => ['999999']], '/saisie/objectifs/nouveau');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        foreach (['name', 'target', 'target_month', 'accounts'] as $field) {
            self::assertSelectorExists("#err-$field", $field);
        }
        $this->submit('/saisie/objectifs/nouveau', ['name' => 'X', 'target' => '10', 'target_month' => '2027-01', 'scope' => 'ailleurs', 'level' => ''], '/saisie/objectifs/nouveau');
        self::assertSelectorExists('#err-scope');
        $this->submit('/saisie/objectifs/nouveau', ['name' => 'X', 'target' => '10', 'target_month' => '2027-01', 'scope' => 'level', 'level' => 'lune'], '/saisie/objectifs/nouveau');
        self::assertSelectorExists('#err-level');
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM savings_goals'));
    }

    public function testAGoalIsChangedThenDeleted(): void
    {
        $id = $this->givenAGoal();
        $crawler = $this->client->request('GET', "/saisie/objectifs/$id");
        self::assertResponseIsSuccessful();
        self::assertSame('12000,00', $crawler->filter('#target')->attr('value'));
        self::assertCount(1, $crawler->filter('input[name="accounts[]"][checked]'));

        $this->submit("/saisie/objectifs/$id", ['name' => 'Apport maison', 'target' => '20000', 'target_month' => '2028-06', 'scope' => 'net', 'level' => ''], "/saisie/objectifs/$id");
        self::assertResponseRedirects('/saisie/objectifs', Response::HTTP_SEE_OTHER);
        $goal = self::service(SavingsGoalRepository::class)->find(self::owner(), $id);
        self::assertNotNull($goal);
        self::assertSame(['Apport maison', 2_000_000, '2028-06', GoalScope::NetWorth, '2026-05', 600_000], [$goal->name, $goal->targetCents, $goal->targetMonth->toString(), $goal->scope, $goal->startMonth->toString(), $goal->startCents], 'starting point kept');

        $this->submit("/saisie/objectifs/$id", ['name' => 'Apport maison', 'target' => 'beaucoup', 'target_month' => '2028-06', 'scope' => 'net', 'level' => ''], "/saisie/objectifs/$id");
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->submit("/saisie/objectifs/$id/supprimer", [], "/saisie/objectifs/$id");
        $this->client->followRedirect();
        self::assertStringContainsString('Objectif « Apport maison » supprimé.', $this->flashes());
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM savings_goals'));
        $this->client->request('GET', "/saisie/objectifs/$id");
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testTheGoalsPageTellsWhetherTheGoalIsOnTrack(): void
    {
        $this->givenAGoal();

        $crawler = $this->client->request('GET', '/objectifs');
        $card = $crawler->filter('section.goal');
        self::assertCount(1, $card);
        self::assertSame('En retard', $card->filter('.goal-head .goal-status')->text());
        self::assertSame('Mettez de côté 450 € par mois pour tenir la date. À votre rythme actuel, 100 € par mois, ce serait en mai 2031.', self::plain($card->filter('.goal-advice')->text()));
        self::assertContains('Rythme constaté : 100,00 € / mois moyenne des 6 derniers mois', self::figures($card));
        self::assertContains('Atteint à ce rythme : mai 2031 3 ans après la date prévue', self::figures($card));
        self::assertCount(6, $card->filter('.goal-history li'));
        self::assertNull($card->filter('details.goal-details')->attr('open'), 'the figures and the curve are folded');
        self::assertStringContainsString('ce n\'est pas un conseil en investissement', $crawler->filter('main')->text());
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('.goals-card', 'no longer on the wealth page');
    }

    public function testAGoalWhoseStatusChangesIsToldAfterTheEntry(): void
    {
        $this->givenAGoal();

        $this->submit('/saisie', ['mois' => '2026-11', 'amounts' => [$this->livret => '11 500']], '/saisie');
        $this->client->followRedirect();

        self::assertStringContainsString('Objectif « Apport » : En retard → En avance.', $this->flashes());
    }

    public function testAGoalInMonthsOfSpendingFollowsTheBudget(): void
    {
        $this->submit('/saisie/objectifs/nouveau', ['name' => 'Précaution', 'kind' => 'spending', 'spending_months' => '6', 'target' => '', 'target_month' => '2027-11', 'scope' => 'accounts', 'level' => '', 'accounts' => [(string) $this->livret]], '/saisie/objectifs/nouveau');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Saisissez d\'abord le budget du foyer', $this->client->getCrawler()->filter('#err-spending_months')->text());

        $owner = self::owner();
        $ids = self::createBudget($owner, 'Camille', 'Logement', 'Loyer', 100_000, '2026-11');
        $this->submit('/saisie/objectifs/nouveau', ['name' => 'Précaution', 'kind' => 'spending', 'spending_months' => '6', 'target' => '', 'target_month' => '2027-11', 'scope' => 'accounts', 'level' => '', 'accounts' => [(string) $this->livret]], '/saisie/objectifs/nouveau');
        self::assertResponseRedirects('/saisie/objectifs', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('6 mois de dépenses', self::plain($crawler->filter('table.goal-list')->text()));
        $crawler = $this->client->request('GET', '/objectifs');
        self::assertContains('Cible : 6 000,00 € novembre 2027 6 mois de dépenses du budget', self::figures($crawler->filter('section.goal')));

        // The spending rises: the target follows.
        $budgets = self::service(BudgetRepository::class);
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-11'), [1 => 300_000], [$ids['line'] => 150_000]));
        $crawler = $this->client->request('GET', '/objectifs');
        self::assertContains('Cible : 9 000,00 € novembre 2027 6 mois de dépenses du budget', self::figures($crawler->filter('section.goal')));

        $this->submit('/saisie/objectifs/nouveau', ['name' => 'X', 'kind' => 'spending', 'spending_months' => '99', 'target' => '', 'target_month' => '2027-11', 'scope' => 'net', 'level' => ''], '/saisie/objectifs/nouveau');
        self::assertStringContainsString('de 1 à 36', $this->client->getCrawler()->filter('#err-spending_months')->text());
    }

    public function testAGoalOfFinancialIndependenceFollowsTheBudgetWithoutTheMainResidence(): void
    {
        $house = self::createAccount('Maison', 'residence_principale', '2020-01-01');
        self::service(StatementRepository::class)->save(self::owner(), $house, Month::fromString('2026-11'), 30_000_000);
        $crawler = $this->client->request('GET', '/saisie/objectifs/nouveau?cible=independance&rendement=2&mois=2048-12');
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('name', 'Indépendance financière');
        self::assertSame('independence', $crawler->filter('#kind option[selected]')->attr('value'));
        self::assertSame('net_excl_residence', $crawler->filter('#scope option[selected]')->attr('value'));
        self::assertSame('4', $crawler->filter('#withdrawal_rate option[selected]')->attr('value'));
        self::assertInputValueSame('assumed_return', '2');
        self::assertInputValueSame('target_month', '2048-12');
        $fields = ['name' => 'Indépendance financière', 'kind' => 'independence', 'withdrawal_rate' => '4', 'assumed_return' => '2', 'spending_months' => '', 'target' => '', 'target_month' => '2048-12', 'scope' => 'net_excl_residence', 'level' => ''];

        // No budget, no spending to cover: the error is told on the withdrawal rate.
        $this->submit('/saisie/objectifs/nouveau', $fields, '/saisie/objectifs/nouveau');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Saisissez d\'abord le budget du foyer', $this->client->getCrawler()->filter('#err-withdrawal_rate')->text());

        // 1 000 € of spending a month: 12 000 € a year ÷ 4 % = 300 000 €, measured without the house.
        self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-11');
        $this->submit('/saisie/objectifs/nouveau', $fields, '/saisie/objectifs/nouveau');
        self::assertResponseRedirects('/saisie/objectifs', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->request('GET', '/objectifs');
        $figures = self::figures($crawler->filter('section.goal'));
        self::assertStringStartsWith('Montant actuel : 6 600,00 € Mesuré sur le patrimoine net hors résidence principale', $figures[1], 'the house is left out');
        self::assertSame('Cible : 300 000,00 € décembre 2048 12 000 € de dépenses par an au budget ÷ 4 %', $figures[2]);
        self::assertStringEndsWith('avec 2 % de rendement réel supposé', $figures[3]);
        $text = self::plain($crawler->filter('main')->text());
        self::assertStringContainsString('ce n\'est pas un conseil en investissement', $text);
        self::assertStringContainsString('Les rendements passés ne préjugent pas des rendements futurs', $text);
        $goal = self::service(SavingsGoalRepository::class)->all(self::owner())[0];
        self::assertSame(400, $goal->withdrawalRate);
        self::assertSame(200, $goal->assumedReturn);

        // The edit page gives the same choices back; an assumed return out of bounds is refused.
        $crawler = $this->client->request('GET', '/saisie/objectifs/' . $goal->id);
        self::assertSame('independence', $crawler->filter('#kind option[selected]')->attr('value'));
        self::assertInputValueSame('assumed_return', '2');
        $this->submit('/saisie/objectifs/' . $goal->id, ['assumed_return' => '20'] + $fields, '/saisie/objectifs/' . $goal->id);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#err-assumed_return');
    }

    public function testTheBudgetsPlannedSavingsAreComparedWithTheEffortNeeded(): void
    {
        $owner = self::owner();
        $ids = self::createBudget($owner, 'Camille', 'Épargne', 'Divers', 1_000, '2026-11');
        $budgets = self::service(BudgetRepository::class);
        $saving = $budgets->createLine($owner, $ids['category'], 'Livret', null, $this->livret);
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-11'), [1 => 300_000], [$ids['line'] => 1_000, $saving => 30_000]));
        $this->givenAGoal();

        $crawler = $this->client->request('GET', '/objectifs');

        self::assertSame('Mettez de côté 450 € par mois pour tenir la date. Votre budget en prévoit 300 € : ajoutez 150 €, ou repoussez la date.', self::plain($crawler->filter('.goal-advice')->text()));
        self::assertContains('Prévu au budget : 300,00 € / mois', self::figures($crawler->filter('section.goal')));
        $chart = $crawler->filter('figure.goal-chart');
        self::assertCount(1, $chart);
        $canvas = $chart->filter('canvas[data-goal-chart]');
        self::assertSame('Projection de l\'objectif Apport', $canvas->attr('aria-label'));
        self::assertStringContainsString('Au rythme actuel : 7 800 € en novembre 2027.', self::plain($chart->filter('figcaption')->text()));
        $data = json_decode((string) $canvas->attr('data-goal-chart'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        // From 2026-05 (first statement) to 2027-11 (target): 19 months.
        self::assertCount(19, (array) ($data['labels'] ?? []));
        self::assertSame([600_000, 610_000], array_slice((array) ($data['actual'] ?? []), 0, 2), 'reached, month after month');
        self::assertSame(780_000, ((array) ($data['projection'] ?? []))[18] ?? null, 'at the current pace by the target month');
        self::assertSame(1_200_000, ((array) ($data['plan'] ?? []))[18] ?? null, 'planned trajectory up to the target');
    }

    public function testAGoalWhoseDatePassedCanBeChangedRightAway(): void
    {
        $id = self::service(SavingsGoalRepository::class)->create(self::owner(), new SavingsGoal(0, 'Voyage', 700_000, Month::fromString('2026-10'), GoalScope::Accounts, null, [$this->livret], Month::fromString('2026-05'), 600_000));

        $advice = $this->client->request('GET', '/objectifs')->filter('.goal-advice');

        self::assertSame('Il manque encore 400 €. L\'échéance est passée : repoussez la date ou ajustez le montant. Modifier l\'objectif', self::plain($advice->text()));
        self::assertSame("/saisie/objectifs/$id", $advice->filter('a')->attr('href'));
    }

    public function testChartJsIsOnlyNamedByThePage(): void
    {
        self::assertCount(0, $this->client->request('GET', '/objectifs')->filter('script[data-chart-library]'), 'no goal, no curve');
        $this->givenAGoal();

        $scripts = $this->client->request('GET', '/objectifs')->filter('script[data-chart-library]');

        self::assertCount(1, $scripts);
        self::assertStringContainsString('/js/goals', (string) $scripts->attr('src'));
        self::assertStringContainsString('/vendor/chart.js/chart.umd.min', (string) $scripts->attr('data-chart-library'), 'loaded by goals.js when a curve is opened');
        self::assertSelectorNotExists('script[src*="chart.umd"]');
    }

    public function testTheGoalsPageInvitesToSetAGoal(): void
    {
        $crawler = $this->client->request('GET', '/objectifs');

        self::assertSelectorTextSame('.empty-state h2', 'Pas encore d\'objectif');
        self::assertCount(1, $crawler->filter('.empty-state a[href="/saisie/objectifs/nouveau"]'));
        self::assertSelectorNotExists('.page-head a', 'nothing to see nor to manage yet');
    }

    public function testTheNumberOfGoalsIsLimited(): void
    {
        for ($i = 0; $i < SavingsGoalRepository::MAX_GOALS; ++$i) {
            $this->givenAGoal();
        }
        $this->client->request('GET', '/saisie/objectifs');
        self::assertSelectorNotExists('a[href="/saisie/objectifs/nouveau"]');

        $this->submit('/saisie/objectifs/nouveau', ['name' => 'Encore', 'target' => '10', 'target_month' => '2027-01', 'scope' => 'net', 'level' => ''], '/objectifs');
        $this->client->followRedirect();
        self::assertStringContainsString('Vous avez déjà 20 objectifs', $this->flashes());
    }

    /** @return list<string> lines of the figures of a goal: "label : value and notes" */
    private static function figures(Crawler $goal): array
    {
        return $goal->filter('.goal-figures > div')->each(static fn(Crawler $line): string => self::plain($line->filter('dt')->text() . ' : ' . $line->filter('dd')->text()));
    }

    /** Text with the spaces of the amounts (narrow no-break, no-break) as plain spaces. */
    private static function plain(string $text): string
    {
        return str_replace(["\u{202F}", "\u{A0}"], ' ', $text);
    }

    /** Goal on the Livret A: 12 000 € by 2027-11, started at 6 000 € in 2026-05 (the Livret grows by 100 € a month). */
    private function givenAGoal(): int
    {
        return self::service(SavingsGoalRepository::class)->create(self::owner(), new SavingsGoal(
            0,
            'Apport',
            1_200_000,
            Month::fromString('2027-11'),
            GoalScope::Accounts,
            null,
            [$this->livret],
            Month::fromString('2026-05'),
            600_000,
        ));
    }
}
