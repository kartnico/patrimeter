<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\ProjectionScenarioRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Simulation › Long term: the net worth without the main residence projected with the user's own assumptions (0 %
 * return by default), its results sent alone while the sliders move, the sets of assumptions saved, opened and
 * deleted, and "Suivre comme objectif". Household of the examples: 100 000 € on a Livret A, 1 000 € of spending a month.
 */
final class ProjectionTest extends FunctionalTestCase
{
    /** @var array<string, string> sliders of the examples */
    private const array SLIDERS = ['horizon' => '30', 'epargne' => '1000', 'r_precaution' => '3', 'r_fonds_euros' => '0', 'r_actions' => '0', 'r_immobilier' => '0', 'r_exotique' => '0', 'inflation' => '2', 'retrait' => '4'];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $livret = self::createAccount('Livret A', 'livret_a', '2020-01-01');
        self::service(StatementRepository::class)->save(self::owner(), $livret, Month::fromString('2026-11'), 10_000_000);
        self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-11');
        $this->logIn();
    }

    public function testTheLongTermTabStartsWithoutAnyReturn(): void
    {
        $crawler = $this->client->request('GET', '/saisie/scenarios/long-terme/nouveau');
        foreach (['precaution', 'fonds_euros', 'actions', 'immobilier', 'exotique'] as $level) {
            self::assertSame('0', $crawler->filter("#lt-r_$level")->attr('value'), "no return suggested for $level");
        }

        // The tab of the simulation only reads: the cards, then the results, no slider.
        $crawler = $this->client->request('GET', '/simulation/long-terme');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('nav.segmented a[aria-current="true"]', 'Long terme');
        self::assertSelectorExists('nav.segmented a[href="/simulation"]');
        self::assertSelectorNotExists('input[type="range"]');
        self::assertSelectorTextContains('.sim-card[aria-current="true"]', 'Valeurs de départ');
        self::assertSelectorExists('.sim-scenarios-head a[href="/saisie/scenarios"]');
        $text = self::plain($crawler->filter('.sim-results')->text());
        self::assertStringContainsString('Projection sans rendement : saisissez vos hypothèses.', $text);
        // 1 000 € × 12 ÷ 4 % = 300 000 €; 100 000 € + 0 € saved (no savings in the budget): never reached.
        self::assertStringContainsString('Indépendance financière non atteinte', $text);
        self::assertStringContainsString('Cible : 300 000 €', $text);
        self::assertStringContainsString('ce n\'est pas un conseil en investissement', $text);
        self::assertStringContainsString('avant impôts et prélèvements sociaux', $text);
        self::assertStringContainsString('Les rendements passés ne préjugent pas des rendements futurs', $text);
        self::assertSelectorExists('svg.proj-chart[role="img"] path.proj-area.level-precaution');
        // Regression (3.13.0, before release): the grid lines ended at the bottom right corner.
        $grid = $crawler->filter('svg.proj-chart line.sim-grid')->first();
        self::assertSame($grid->attr('y1'), $grid->attr('y2'), 'horizontal grid line');
        // Regression (4.4.0): a single drawing, whose figures were 4 px high on a phone.
        $narrow = $crawler->filter('svg.proj-chart.is-narrow');
        self::assertSame('0 0 360 240', $narrow->attr('viewBox'), 'about one unit per pixel');
        self::assertCount($narrow->count(), $crawler->filter('svg.proj-chart.is-wide'));
        $goal = (string) $crawler->filter('a.btn:contains("Suivre comme objectif")')->attr('href');
        self::assertStringStartsWith('/saisie/objectifs/nouveau?cible=independance&retrait=4', $goal);
    }

    public function testTheResultsFollowTheSlidersWithoutSavingAnything(): void
    {
        $this->submit('/saisie/scenarios/long-terme/resultat', self::SLIDERS, '/saisie/scenarios/long-terme/nouveau');
        self::assertResponseIsSuccessful();
        $text = self::plain($this->client->getCrawler()->text());
        self::assertStringContainsString('Indépendance financière vers', $text);
        self::assertStringNotContainsString('Projection sans rendement', $text);
        self::assertStringNotContainsString('<html', $this->body(), 'the results alone');

        // Without JavaScript: the whole page, with the sliders as sent.
        $this->submit('/saisie/scenarios/long-terme/apercu', self::SLIDERS, '/saisie/scenarios/long-terme/nouveau');
        self::assertResponseIsSuccessful();
        self::assertSame('3', $this->client->getCrawler()->filter('#lt-r_precaution')->attr('value'));
        self::assertSame(0, self::service(ProjectionScenarioRepository::class)->count(self::owner()), 'nothing saved');
    }

    public function testALongTermScenarioIsCreatedChangedAndDeletedInTheMonthlyEntry(): void
    {
        // "+ Nouveau scénario" asks which kind.
        $crawler = $this->client->request('GET', '/saisie/scenarios');
        self::assertSame('/saisie/scenarios/choix', $crawler->filter('.page-head a.btn-primary')->attr('href'));
        $this->client->request('GET', '/saisie/scenarios/choix');
        self::assertSelectorExists('a[href="/saisie/scenarios/nouveau"]');
        self::assertSelectorExists('a[href="/saisie/scenarios/long-terme/nouveau"]');

        $new = '/saisie/scenarios/long-terme/nouveau';
        $this->submit($new, ['nom' => ''] + self::SLIDERS, $new);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#err-nom');

        $this->submit($new, ['nom' => 'Prudent'] + self::SLIDERS, $new);
        self::assertResponseRedirects('/saisie/scenarios', Response::HTTP_SEE_OTHER);
        $saved = self::service(ProjectionScenarioRepository::class)->all(self::owner());
        self::assertCount(1, $saved);
        self::assertSame(300, $saved[0]->assumptions->return(Level::Precaution));
        self::assertSame(100_000, $saved[0]->assumptions->monthlySaving);
        $this->client->followRedirect();
        self::assertStringContainsString('Scénario « Prudent » enregistré.', $this->flashes());
        self::assertSelectorTextContains('.projection-list', 'Prudent');

        // Opened, changed, then saved again as a new scenario.
        $edit = '/saisie/scenarios/long-terme/' . $saved[0]->id;
        $crawler = $this->client->request('GET', $edit);
        self::assertSelectorTextContains('h1', 'Prudent');
        self::assertSame((string) $saved[0]->id, $crawler->filter('input[name="hypotheses"]')->attr('value'));
        $fields = ['nom' => 'Prudent', 'hypotheses' => (string) $saved[0]->id, 'r_precaution' => '1.5'] + self::SLIDERS;
        $this->submit($edit, $fields, $edit);
        self::assertSame(150, self::service(ProjectionScenarioRepository::class)->find(self::owner(), $saved[0]->id)?->assumptions->return(Level::Precaution));
        $this->submit($edit, ['nom' => 'Audacieux', 'comme' => 'nouveau'] + $fields, $edit);
        self::assertSame(2, self::service(ProjectionScenarioRepository::class)->count(self::owner()));

        // Its results in Simulation › Long term; deleted from its settings.
        $this->client->request('GET', '/simulation/long-terme?hypotheses=' . $saved[0]->id);
        self::assertSelectorTextContains('.sim-selected-title', 'Prudent');
        $this->client->request('GET', '/simulation/long-terme?hypotheses=' . $saved[0]->id . '&jeu=basses');
        self::assertSelectorTextContains('.sim-selected-title', 'Hypothèses basses : Prudent');
        $this->submit($edit . '/supprimer', [], $edit);
        self::assertResponseRedirects('/saisie/scenarios', Response::HTTP_SEE_OTHER);
        self::assertSame(1, self::service(ProjectionScenarioRepository::class)->count(self::owner()));
        $this->client->request('GET', '/simulation/long-terme?hypotheses=' . $saved[0]->id);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testPensionsEventsCardsAndMilestonesOfTheFullVersion(): void
    {
        // The household with a year of birth: the ages and the pensions can be told.
        $budgets = self::service(BudgetRepository::class);
        $household = $budgets->household(self::owner());
        self::assertNotNull($household);
        $budgets->saveHousehold(self::owner(), new Household($household->adults, [], 3, 1, [1 => 1988]));

        $crawler = $this->client->request('GET', '/simulation/long-terme');
        $cards = self::plain($crawler->filter('.sim-cards')->text());
        foreach (['Hypothèses basses', 'Rendements − 1,5 point', 'Valeurs de départ', 'Hypothèses hautes'] as $card) {
            self::assertStringContainsString($card, $cards);
        }
        $this->client->request('GET', '/saisie/scenarios/long-terme/nouveau');
        self::assertSelectorExists('label[for="lt-pension-age-1"]');
        self::assertSelectorExists('#lt-evt-nom-0');
        self::assertSelectorExists('#lt-evt-montant-0:not([inputmode])', 'an expense is negative, and the number pad of an iPhone has no minus sign');

        $fields = ['pension_age' => [1 => '64'], 'pension' => [1 => '500'], 'evt_nom' => ['Héritage', ''], 'evt_annee' => ['2030', ''], 'evt_montant' => ['50 000', ''], 'evt_niveau' => ['actions', 'precaution']] + self::SLIDERS;
        $this->submit('/saisie/scenarios/long-terme/resultat', $fields, '/saisie/scenarios/long-terme/nouveau');
        $text = self::plain($this->client->getCrawler()->text());
        self::assertStringContainsString('en comptant vos pensions', $text);
        self::assertStringContainsString('Sans les pensions', $text);
        self::assertStringContainsString('Trois jeux d\'hypothèses', $text);
        self::assertSelectorExists('svg polyline.proj-line.is-low');
        self::assertSelectorExists('svg polyline.proj-line.is-high');
        self::assertStringContainsString('Sobre : les besoins seuls', $text);
        self::assertStringContainsString('Confortable : + 25 %', $text);
        self::assertStringContainsString('Repères en chemin', $text);
        self::assertStringContainsString('Indépendance financière, pensions comprises.', $text);

        // Saved with them; a faulty event refuses the save.
        $this->submit('/saisie/scenarios/long-terme/nouveau', ['nom' => 'Avec retraite', 'evt_montant' => ['abc', '']] + $fields, '/saisie/scenarios/long-terme/nouveau');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorExists('#err-event-0');
        $this->submit('/saisie/scenarios/long-terme/nouveau', ['nom' => 'Avec retraite'] + $fields, '/saisie/scenarios/long-terme/nouveau');
        $saved = self::service(ProjectionScenarioRepository::class)->all(self::owner())[0];
        self::assertSame(64, $saved->assumptions->pensions[0]->age);
        self::assertSame(50_000, $saved->assumptions->pensions[0]->monthlyCents);
        self::assertSame(5_000_000, $saved->assumptions->events[0]->amountCents);
        $crawler = $this->client->request('GET', '/saisie/scenarios/long-terme/' . $saved->id);
        self::assertSame('64', $crawler->filter('#lt-pension-age-1')->attr('value'));
        self::assertSame('Héritage', $crawler->filter('#lt-evt-nom-0')->attr('value'));
        $this->client->request('GET', '/simulation/long-terme?hypotheses=' . $saved->id);
        self::assertSelectorTextContains('.sim-card[aria-current="true"]', 'Avec retraite');
    }

    public function testTheWealthPageShowsIndependenceAndTomorrow(): void
    {
        // 100 000 € of a 300 000 € target: a third.
        $crawler = $this->client->request('GET', '/');
        $tile = $crawler->filter('.summary-figures div')->reduce(static fn($div): bool => str_contains($div->text(), 'Indépendance financière'));
        self::assertCount(1, $tile);
        self::assertStringContainsString('33 % de la cible', self::plain($tile->text()));
        self::assertSame('/simulation/long-terme', $tile->filter('a')->attr('href'));

        $crawler = $this->client->request('GET', '/?periode=demain');
        self::assertSelectorTextContains('#historique .segmented a[aria-current="true"]', 'Et demain ?');
        $history = self::plain($crawler->filter('#historique')->text());
        self::assertStringContainsString('Dans 30 ans, en 2056 : ', $history);
        self::assertStringContainsString('selon les hypothèses basses ou hautes', $history);
        self::assertStringContainsString('Valeurs projetées tous les cinq ans', $history);
        self::assertStringContainsString('valeurs de départ', $history);
        self::assertStringContainsString('ce n\'est pas un conseil en investissement', $history);
        // The past, then one point a year; each line of the projection named at its end.
        $data = self::curve($crawler);
        self::assertCount($data['past'] + 30, $data['points']);
        self::assertSame('En 2056, en euros d\'aujourd\'hui', $data['points'][$data['past'] + 29][1]);
        self::assertNull($data['points'][$data['past'] + 29][4], 'no month to open');
        self::assertCount(1, $crawler->filter('svg.is-wide .curve-band'));
        self::assertStringContainsString('HautesVousBasses', implode('', $crawler->filter('svg.is-wide .is-start:not(.is-name)')->each(static fn($label): string => $label->text())));
        self::assertSelectorNotExists('[data-curve-events]', 'no one-off event in the starting values');

        // With a set saved: the last one, named, and the tile opens it.
        $this->submit('/saisie/scenarios/long-terme/nouveau', ['nom' => 'Prudent'] + self::SLIDERS, '/saisie/scenarios/long-terme/nouveau');
        $id = self::service(ProjectionScenarioRepository::class)->all(self::owner())[0]->id;
        $crawler = $this->client->request('GET', '/?periode=demain');
        self::assertStringContainsString('(Prudent)', self::plain($crawler->filter('#historique')->text()));
        self::assertSelectorExists('.summary-figures a[href="/simulation/long-terme?hypotheses=' . $id . '"]');

        // Another one created, then the first one changed: the one saved last is shown.
        $this->submit('/saisie/scenarios/long-terme/nouveau', ['nom' => 'Audacieux'] + self::SLIDERS, '/saisie/scenarios/long-terme/nouveau');
        $this->submit('/saisie/scenarios/long-terme/' . $id, ['nom' => 'Prudent', 'hypotheses' => (string) $id] + self::SLIDERS, '/saisie/scenarios/long-terme/' . $id);
        $crawler = $this->client->request('GET', '/?periode=demain');
        self::assertStringContainsString('(Prudent)', self::plain($crawler->filter('#historique')->text()), 'regression (3.13.0, review): the last changed, not the last created');

        // Another month than the current one: no projection.
        $this->client->request('GET', '/?mois=2026-10&periode=demain');
        self::assertSelectorNotExists('#historique .segmented a[aria-current="true"]:contains("Et demain")');
    }

    /** Each one-off event can be left out of "Et demain ?", to see what it changes; the set saved does not change. */
    public function testAnEventLeftOutOfTomorrow(): void
    {
        $this->submit('/saisie/scenarios/long-terme/nouveau', ['nom' => 'Avec événements', 'evt_nom' => ['Héritage', 'Travaux'], 'evt_annee' => ['2035', '2030'], 'evt_montant' => ['50 000', '-20 000'], 'evt_niveau' => ['actions', 'precaution']] + self::SLIDERS, '/saisie/scenarios/long-terme/nouveau');

        $crawler = $this->client->request('GET', '/?periode=demain');
        self::assertSame(['Travaux', 'Héritage'], $crawler->filter('svg.is-wide .curve-mark-line + .is-name')->each(static fn($label): string => $label->text()), 'in the order of the years');
        $boxes = $crawler->filter('[data-curve-events] input[type="checkbox"]');
        self::assertSame(['0', '1'], $boxes->each(static fn($box): string => (string) $box->attr('value')));
        self::assertCount(2, $boxes->reduce(static fn($box): bool => $box->attr('checked') !== null));
        $both = self::curve($crawler)['points'];

        // The form without the box of the inheritance.
        $crawler = $this->client->request('GET', '/?mois=2026-11&periode=demain&evenements=1&avec%5B%5D=1');
        self::assertSame(['Travaux'], $crawler->filter('svg.is-wide .curve-mark-line + .is-name')->each(static fn($label): string => $label->text()));
        self::assertCount(1, $crawler->filter('[data-curve-events] input[type="checkbox"][checked]'));
        $without = self::curve($crawler)['points'];
        self::assertSame($both[count($both) - 24], $without[count($without) - 24], 'unchanged before 2035');
        self::assertNotSame($both[count($both) - 1][2], $without[count($without) - 1][2]);

        // None, or anything unreadable: no event counted, and no error.
        foreach (['evenements=1', 'evenements=1&avec=1', 'evenements=1&avec%5B%5D=7&avec%5B%5D%5Bx%5D=0'] as $query) {
            $crawler = $this->client->request('GET', '/?periode=demain&' . $query);
            self::assertResponseIsSuccessful($query);
            self::assertCount(0, $crawler->filter('svg.is-wide .curve-mark-line'), $query);
        }
        self::assertCount(2, self::service(ProjectionScenarioRepository::class)->all(self::owner())[0]->assumptions->events);
    }

    /** @return array{past: int, points: list<array{int, string, list<string>, list<int>, ?string}>} */
    private static function curve(\Symfony\Component\DomCrawler\Crawler $crawler): array
    {
        $data = json_decode($crawler->filter('[data-curve-points]')->text(null, false), true, 8, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array{past: int, points: list<array{int, string, list<string>, list<int>, ?string}>} $data */
        return $data;
    }

    /**
     * Regression (3.13.0, review): the comparison of a low or high card was shifted twice (around the variant), and
     * failed at the bounds of the sliders.
     */
    public function testTheLowAndHighCardsKeepTheComparisonAroundTheSetEntered(): void
    {
        foreach (['10' => 'hautes', '-2' => 'basses'] as $return => $variant) {
            $this->submit('/saisie/scenarios/long-terme/nouveau', ['nom' => "Borne $return", 'r_precaution' => $return] + self::SLIDERS, '/saisie/scenarios/long-terme/nouveau');
            $set = array_values(array_filter(self::service(ProjectionScenarioRepository::class)->all(self::owner()), static fn($s): bool => $s->name === "Borne $return"))[0];
            $base = $this->client->request('GET', '/simulation/long-terme?hypotheses=' . $set->id);
            $yours = $base->filter('polyline.proj-line.is-yours')->attr('points');
            $crawler = $this->client->request('GET', '/simulation/long-terme?hypotheses=' . $set->id . '&jeu=' . $variant);
            self::assertResponseIsSuccessful("$variant at $return %");
            self::assertSame($yours, $crawler->filter('polyline.proj-line.is-yours')->attr('points'), "$variant: the solid line stays the set entered");
        }
    }

    public function testTheHardKnockTabLeadsToTheLongTerm(): void
    {
        $this->client->request('GET', '/simulation');
        self::assertSelectorTextContains('nav.segmented a[aria-current="true"]', 'Coup dur');
        self::assertSelectorExists('nav.segmented a[href="/simulation/long-terme"]');
    }

    /** Text with its no-break spaces (amounts, punctuation) as plain spaces. */
    private static function plain(string $text): string
    {
        return (string) preg_replace('/[\x{00A0}\x{202F}\s]+/u', ' ', $text);
    }
}
