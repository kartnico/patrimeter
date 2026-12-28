<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** History of the net worth, at the bottom of the wealth page (HistoryChart, WealthCurveSvg). */
final class HistoryTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testNoCurveWithoutStatements(): void
    {
        self::createAccount('PEA', 'pea', '2020-01-01');
        $this->client->request('GET', '/');

        self::assertSelectorNotExists('#historique');
        self::assertSelectorNotExists('script[src*="/js/curve"]');
    }

    public function testTheCurveClosesThePageWithEveryMonth(): void
    {
        $id = self::createAccount('PEA', 'pea', '2020-01-01');
        self::balances($id, ['2024-01' => 100_000, '2026-11' => 150_000]);

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        // The pyramid stays at the top, the history is the last section; its links keep the month and come back to it.
        self::assertCount(1, $crawler->filter('main > .summary ~ .dashboard-grid .pyramid-card'));
        self::assertSame('historique', $crawler->filter('main > section')->last()->attr('id'));
        self::assertSame(['/?mois=2026-11&periode=12#historique', '/?mois=2026-11&periode=60#historique', '/?mois=2026-11&periode=tout#historique'], array_slice($crawler->filter('#historique .segmented a')->each(static fn(Crawler $link): string => (string) $link->attr('href')), 0, 3));
        self::assertSame('Tout', $crawler->filter('.segmented a[aria-current="true"]')->text());
        self::assertSame('+500,00 € (+50,00 %) depuis janvier 2024', self::plain($crawler->filter('#historique .summary-variation')->text()));

        // Drawn by the server, for a computer and for a phone: without any debt, the net worth alone.
        self::assertCount(2, $crawler->filter('.curve-plot svg.curve-chart[role="img"]'));
        self::assertSame('Courbe du patrimoine net, de janvier 2024 à novembre 2026 : de 1 000 € à 1 500 €.', self::plain((string) $crawler->filter('svg.curve-chart')->attr('aria-label')));
        self::assertCount(1, $crawler->filter('svg.is-wide .curve-line'));
        self::assertSame(['Net 1 500 €'], self::reading($crawler));
        self::assertSame(['0 €', '500 €', '1 k€', '1,5 k€'], self::labels($crawler, 'is-end'));
        self::assertSame(['2024', '2025', '2026'], self::labels($crawler, null));

        $data = self::data($crawler);
        self::assertSame(35, $data['past'], 'January 2024 to November 2026');
        self::assertCount(35, $data['points']);
        self::assertSame([0, 'Janvier 2024', ["1\u{202F}000\u{A0}€", "1\u{202F}000\u{A0}€", "0\u{A0}€"], [6666, 6666, 0], '2024-01'], $data['points'][0]);
        self::assertSame([10_000, 'Novembre 2026'], array_slice($data['points'][34], 0, 2));
        self::assertCount(35, $crawler->filter('.curve-table tbody tr'));
        self::assertCount(3, $crawler->filter('.curve-table thead th'));
    }

    public function testAYearCoversTheSameMonthOfTheYearBefore(): void
    {
        self::balances(self::createAccount('PEA', 'pea', '2020-01-01'), ['2020-01' => 100, '2026-06' => 200]);

        $crawler = $this->client->request('GET', '/?periode=12');

        self::assertSame('1 an', $crawler->filter('.segmented a[aria-current="true"]')->text());
        self::assertCount(13, $crawler->filter('.curve-table tbody tr'));
        self::assertStringContainsString('depuis novembre 2025', $crawler->filter('#historique .summary-variation')->text());
        // The year with the first and the last month only.
        self::assertSame(['nov. 2025', 'janv.', 'mars', 'mai', 'juil.', 'sept.', 'nov. 2026'], self::labels($crawler, null));

        // Unknown period (one of an older version included): everything.
        foreach (['inconnue', '24', ''] as $period) {
            $crawler = $this->client->request('GET', '/?vue=niveaux&periode=' . $period);
            self::assertSame('Tout', $crawler->filter('.segmented a[aria-current="true"]')->text());
            self::assertCount(83, $crawler->filter('.curve-table tbody tr'));
        }
    }

    public function testOwnedOwedAndWhatHappenedOnTheWay(): void
    {
        self::balances(self::createAccount('Livret A', 'livret_a', '2024-01-01'), ['2024-01' => 5_000_000]);
        self::balances(self::createAccount('Maison', 'residence_principale', '2025-03-01'), ['2025-03' => 20_000_000]);
        self::balances(self::createAccount('Prêt maison', 'credit_immo_rp', '2025-03-01'), ['2025-03' => 15_000_000]);
        $car = self::createAccount('Crédit <auto>', 'credit_conso', '2024-01-01');
        self::balances($car, ['2024-01' => 300_000]);
        self::service(AccountRepository::class)->archive(self::owner(), $car, '2026-02-10');

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Net 100 000 €', 'Brut 250 000 €', 'Dettes 150 000 €'], self::reading($crawler));
        self::assertCount(3, $crawler->filter('svg.is-wide .curve-line'));
        self::assertSame(['Brut', 'Dettes', 'Net'], self::labels($crawler, 'is-start'), 'each line named at its end, from the top');
        // A property added and a loan ended; the loan that comes with the property adds nothing.
        self::assertCount(2, $crawler->filter('svg.is-wide .curve-mark'));
        self::assertSame(['Maison', 'Crédit <auto>'], self::labels($crawler, 'is-name'));
        self::assertSame([], $crawler->filter('svg.is-narrow .is-name')->each(static fn(Crawler $label): string => $label->text()), 'no room for the names on a phone');
        $labels = array_column(self::data($crawler)['points'], 1);
        self::assertSame('Mars 2025 · Bien ajouté : Maison', $labels[14]);
        self::assertSame('Février 2026 · Crédit terminé : Crédit <auto>', $labels[25]);
        self::assertCount(5, $crawler->filter('.curve-table thead th'));

        // The first month of the curve starts with what was already there.
        self::assertCount(0, $this->client->request('GET', '/?mois=2025-03&periode=1')->filter('svg.is-wide .curve-mark')->reduce(static fn(Crawler $mark, int $index): bool => $index > 0));
    }

    /** Debts larger than what is owned: the scale goes below zero, and the area stays between the line and zero. */
    public function testANetWorthBelowZero(): void
    {
        self::balances(self::createAccount('Compte courant', 'compte_courant', '2026-01-01'), ['2026-01' => 100_000]);
        self::balances(self::createAccount('Prêt étudiant', 'pret_etudiant', '2026-01-01'), ['2026-01' => 1_000_000]);

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['Net −9 000 €', 'Brut 1 000 €', 'Dettes 10 000 €'], self::reading($crawler));
        self::assertSame(['−10 k€', '−5 k€', '0 €', '5 k€', '10 k€'], self::labels($crawler, 'is-end'));
    }

    public function testASingleMonthIsAPoint(): void
    {
        self::balances(self::createAccount('PEA', 'pea', '2026-11-01'), ['2026-11' => 100_000]);

        $crawler = $this->client->request('GET', '/');

        self::assertCount(1, self::data($crawler)['points']);
        self::assertCount(1, $crawler->filter('svg.is-wide .curve-cursor circle'));
        self::assertSame(['nov. 2026'], self::labels($crawler, null));
        self::assertSelectorNotExists('#historique .summary-variation', 'nothing to compare with yet');
    }

    public function testNoScriptFromElsewhereAndNoChartLibrary(): void
    {
        self::balances(self::createAccount('PEA', 'pea'), ['2026-11' => 1]);
        $sources = $this->client->request('GET', '/')->filter('script[src]')->each(static fn(Crawler $script): string => (string) $script->attr('src'));

        self::assertNotEmpty($sources);
        foreach ($sources as $source) {
            self::assertStringStartsWith('/assets/', $source, 'no CDN');
            self::assertStringNotContainsString('chart.umd', $source);
        }
        self::assertTrue((bool) array_filter($sources, static fn(string $source): bool => str_contains($source, '/js/curve')));
    }

    /** @param array<string, int> $balances month => cents */
    private static function balances(int $account, array $balances): void
    {
        foreach ($balances as $month => $cents) {
            self::service(StatementRepository::class)->save(self::owner(), $account, Month::fromString($month), $cents);
        }
    }

    /** @return list<string> the figures read above the curve */
    private static function reading(Crawler $crawler): array
    {
        return $crawler->filter('[data-curve-figures="past"] > div')->each(static fn(Crawler $figure): string => self::plain($figure->filter('dt')->text() . ' ' . $figure->filter('dd')->text()));
    }

    /** @return list<string> labels of the drawing for a computer: dates (null), or those of a class */
    private static function labels(Crawler $crawler, ?string $class): array
    {
        return array_values(array_filter($crawler->filter('svg.is-wide text')->each(static function (Crawler $label) use ($class): string {
            $classes = explode(' ', (string) $label->attr('class'));
            $kept = match ($class) {
                null => $classes === ['curve-label'],
                'is-name' => in_array('is-name', $classes, true),
                default => in_array($class, $classes, true) && !in_array('is-name', $classes, true),
            };

            return $kept ? self::plain($label->text()) : '';
        }), static fn(string $text): bool => $text !== ''));
    }

    /** @return array{past: int, points: list<array{int, string, list<string>, list<int>, ?string}>} */
    private static function data(Crawler $crawler): array
    {
        $data = json_decode($crawler->filter('script[type="application/json"][data-curve-points]')->text(null, false), true, 8, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array{past: int, points: list<array{int, string, list<string>, list<int>, ?string}>} $data */
        return $data;
    }

    private static function plain(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(["\u{202F}", "\u{A0}"], ' ', $text)) ?? '');
    }
}
