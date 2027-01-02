<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Domain\Budget\BudgetCategory;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\BudgetLine;
use Patrimeter\Domain\Budget\BudgetOverview;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Month;
use Patrimeter\Twig\BudgetSankeySvg;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/** Budget flows in SVG: nodes, proportional flows, accessibility, without inline style (drawing: FlowDiagramTest). */
final class BudgetSankeySvgTest extends TestCase
{
    public function testRendersIncomesBudgetGroupsAndCategories(): void
    {
        $svg = self::render(self::overview([1 => 300_000, 2 => 100_000], [1 => 150_000, 2 => 50_000, 3 => 40_000, 4 => 0]));

        $doc = new \DOMDocument();
        self::assertTrue($doc->loadXML($svg), 'SVG bien formé');
        $nodes = self::classes($doc, 'rect', 'sankey-node');
        // 2 incomes, the budget, needs and wants (empty savings), the remaining money, 3 categories (Holidays, empty, is not there).
        self::assertCount(9, $nodes);
        self::assertSame(2, self::withClass($nodes, 'is-income'));
        self::assertSame(1, self::withClass($nodes, 'is-available'));
        self::assertSame(0, self::withClass($nodes, 'is-savings'));
        self::assertSame(0, self::withClass($nodes, 'is-overrun'));
        self::assertCount(8, self::classes($doc, 'path', 'sankey-link'), '2 + 3 + 3 flux');
        self::assertStringContainsString('Revenus d’Alex <b>', html_entity_decode($svg), 'prénom échappé, puis restitué');
        self::assertStringContainsString('Logement', $svg);
        self::assertStringNotContainsString('Vacances', $svg);
        self::assertStringContainsString('Sam · ', html_entity_decode($svg), 'catégorie propre : adulte et montant en seconde ligne');
        self::assertStringContainsString('(cible 50 %)', $svg);
        self::assertStringContainsString('role="img"', $svg);
        self::assertStringContainsString('aria-label="Répartition des revenus du foyer, novembre 2026. Revenus du foyer : ', $svg);
        self::assertStringNotContainsString('style=', $svg, 'aucun style inline (CSP)');
        self::assertStringNotContainsString('<b>', $svg, 'texte échappé');
    }

    /** On a phone: three columns, names alone, shares without decimals; the categories are listed by group instead. */
    public function testThePhoneDrawingStopsAtTheGroups(): void
    {
        $overview = self::overview([1 => 300_000, 2 => 100_000], [1 => 150_000, 2 => 50_000, 3 => 40_000, 4 => 0]);
        $svg = html_entity_decode(self::render($overview, 'is-narrow'));

        self::assertStringContainsString('viewBox="0 0 340 ', $svg);
        self::assertSame(6, substr_count($svg, 'class="sankey-node '), '2 incomes, the budget, needs, wants, the remaining money');
        self::assertStringNotContainsString('Revenus de', $svg);
        self::assertStringContainsString('>Sam</tspan>', $svg);
        self::assertMatchesRegularExpression('~>Budget · 4\h000\h€</tspan>~u', $svg);
        self::assertMatchesRegularExpression('~>1\h900\h€ · 48\h%</tspan>~u', $svg, 'needs: 47.5 % of the incomes');
        self::assertStringNotContainsString('Logement', $svg);

        self::assertSame([
            ['key' => 'needs', 'label' => 'Besoins', 'categories' => [['name' => 'Logement', 'cents' => 150_000], ['name' => 'Courses', 'cents' => 40_000]]],
            ['key' => 'wants', 'label' => 'Envies', 'categories' => [['name' => "Loisirs de Sam\u{A0}· Sam", 'cents' => 50_000]]],
        ], (new BudgetSankeySvg(new IdentityTranslator()))->groups($overview), 'a group without spending is left out');
    }

    /** A single earner needs no name; a child who earns too brings it back. */
    public function testTheOnlyIncomeIsNotNamed(): void
    {
        self::assertStringContainsString('>Revenus</tspan>', self::render(self::singleParent([])));
        $svg = self::render(self::singleParent([1 => 30_000]));
        self::assertStringContainsString('>Revenus d’Alex</tspan>', $svg);
        self::assertStringContainsString('data-part="member-child-1"', $svg);
    }

    /** Each part carries its keys for the highlight: its own first, then its group and its member. */
    public function testEachPartCarriesWhatItBelongsTo(): void
    {
        $overview = self::overview([1 => 300_000, 2 => 100_000], [1 => 150_000, 2 => 50_000, 3 => 40_000, 4 => 0]);
        $doc = new \DOMDocument();
        $doc->loadXML(self::render($overview));

        $parts = array_map(static fn(\DOMElement $node): string => $node->getAttribute('data-part'), self::classes($doc, 'rect', 'sankey-node'));
        self::assertSame(['member-1', 'member-2', 'budget', 'needs', 'wants', 'available', 'category-1 needs', 'category-3 needs', 'category-2 wants member-2'], $parts);
        self::assertSame('category-2 wants member-2', self::classes($doc, 'path', 'sankey-link')[7]->getAttribute('data-part'), 'a flow: the keys of the node it leads to');
        self::assertCount(9, self::classes($doc, 'g', 'sankey-label'));

        $translator = new IdentityTranslator();
        $filters = (new BudgetSankeySvg($translator))->filters($overview);
        self::assertSame(['member-1' => 'Alex <b>', 'member-2' => 'Sam'], $filters['members']);
        self::assertSame(['needs' => 'Besoins', 'wants' => 'Envies', 'available' => 'Disponible'], $filters['types'], 'only what the flow shows');
    }

    public function testFlowsAreProportionalToTheirAmount(): void
    {
        $svg = self::render(self::overview([1 => 300_000, 2 => 100_000], [1 => 150_000, 2 => 50_000, 3 => 40_000, 4 => 0]));

        $doc = new \DOMDocument();
        $doc->loadXML($svg);
        $heights = [];
        foreach (self::classes($doc, 'path', 'sankey-link') as $path) {
            self::assertSame(1, preg_match('/ ([\d.]+)V([\d.]+)C/', $path->getAttribute('d'), $edge), 'right edge of the ribbon');
            $heights[$path->getAttribute('class')][] = (float) $edge[2] - (float) $edge[1];
        }
        // Incomes 300,000 and 100,000: flows in a ratio of 3 to 1.
        self::assertEqualsWithDelta(3.0, $heights['sankey-link is-income'][0] / $heights['sankey-link is-income'][1], 0.02);
        // Needs (Housing 150,000 + Groceries 40,000) against wants (Sam's Leisure 50,000).
        self::assertEqualsWithDelta(190_000 / 50_000, $heights['sankey-link is-needs'][0] / $heights['sankey-link is-wants'][0], 0.03);
    }

    public function testAnOverspendFeedsTheBudgetAndLeavesNothingAvailable(): void
    {
        $svg = self::render(self::overview([1 => 100_000], [1 => 150_000, 2 => 0, 3 => 0, 4 => 0]));

        self::assertStringContainsString('sankey-node is-overrun', $svg);
        self::assertStringNotContainsString('is-available', $svg);
        self::assertStringContainsString('Dépassement', $svg);
    }

    public function testNothingToDrawWithoutIncomeNorSpending(): void
    {
        self::assertSame('', self::render(self::overview([], [])));
    }

    public function testLongNamesAreShortenedButKeptInTheTooltip(): void
    {
        $household = new Household([1 => 'Alex']);
        $long = 'Une catégorie au nom vraiment très long pour le graphique';
        $overview = new BudgetOverview($household, new MonthlyBudget(Month::fromString('2026-11'), [1 => 100_000], [1 => 10_000]), [new BudgetCategory(1, $long, BudgetGroup::Needs)], [new BudgetLine(1, 1, 'Poste')]);

        $svg = self::render($overview);

        self::assertMatchesRegularExpression('~<tspan class="sankey-name">Une catégorie au [a-z ]{1,12}…</tspan>~u', $svg);
        self::assertStringContainsString('<title>' . $long . ' · ', $svg);
    }

    /**
     * Couple: Housing (shared, needs), Sam's Leisure (Sam's own, wants), Groceries (shared, needs), Holidays (shared,
     * savings).
     *
     * @param array<int, int> $incomes
     * @param array<int, int> $amounts item => cents
     */
    private static function overview(array $incomes, array $amounts): BudgetOverview
    {
        $household = new Household([1 => 'Alex <b>', 2 => 'Sam']);
        $categories = [
            new BudgetCategory(1, 'Logement', BudgetGroup::Needs),
            new BudgetCategory(2, 'Loisirs de Sam', BudgetGroup::Wants, 2),
            new BudgetCategory(3, 'Courses', BudgetGroup::Needs),
            new BudgetCategory(4, 'Vacances', BudgetGroup::Savings),
        ];
        $lines = [new BudgetLine(1, 1, 'Loyer'), new BudgetLine(2, 2, 'Sport'), new BudgetLine(3, 3, 'Courses'), new BudgetLine(4, 4, 'Vacances')];

        return new BudgetOverview($household, new MonthlyBudget(Month::fromString('2026-11'), $incomes, $amounts), $categories, $lines);
    }

    /** @param array<int, int> $childIncomes */
    private static function singleParent(array $childIncomes): BudgetOverview
    {
        return new BudgetOverview(new Household([1 => 'Alex'], children: [1 => 'Lou'], nextChildId: 2), new MonthlyBudget(Month::fromString('2026-11'), [1 => 100_000], [], childIncomes: $childIncomes), [], []);
    }

    /** One of the two drawings of the flow: for a computer, or for a phone (is-narrow). */
    private static function render(BudgetOverview $overview, string $frame = 'is-wide'): string
    {
        $translator = new IdentityTranslator();
        $translator->setLocale('fr');
        preg_match('~<svg class="sankey ' . $frame . '".*?</svg>~s', (new BudgetSankeySvg($translator))->render($overview), $drawing);

        return $drawing[0] ?? '';
    }

    /** @return list<\DOMElement> $tag elements whose class contains $class */
    private static function classes(\DOMDocument $doc, string $tag, string $class): array
    {
        $found = [];
        foreach ($doc->getElementsByTagName($tag) as $element) {
            if (str_contains(' ' . $element->getAttribute('class') . ' ', " $class ")) {
                $found[] = $element;
            }
        }

        return $found;
    }

    /** @param list<\DOMElement> $elements */
    private static function withClass(array $elements, string $class): int
    {
        return count(array_filter($elements, static fn(\DOMElement $element): bool => str_contains($element->getAttribute('class'), $class)));
    }
}
