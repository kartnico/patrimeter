<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Domain\Goal\GoalOverview;
use Patrimeter\Domain\Goal\GoalPart;
use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Level;
use Patrimeter\Tests\Support\GoalFixtures;
use Patrimeter\Twig\GoalFlowSvg;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/** Flow of a savings goal in SVG, for a computer and for a phone (drawing itself: FlowDiagramTest). */
final class GoalFlowSvgTest extends TestCase
{
    public function testTheAccountsFillTheTargetWithWhatIsComingAndWhatIsMissing(): void
    {
        $svg = self::render(GoalFixtures::progress(600_000, 660_000), GoalFixtures::parts(['Livret A' => 500_000, 'LDDS <i>' => 160_000]));

        self::assertSame([
            ['part-0 saved goal', 'is-savings', 'Livret A', '5 000 €'],
            ['part-1 saved goal', 'is-savings', 'LDDS <i>', '1 600 €'],
            ['saved goal', 'is-savings', 'Déjà épargné', '6 600 € · 55 %'],
            ['coming goal', 'is-needs', 'À votre rythme', '+1 200 € · 10 %'],
            ['missing goal', 'is-wants', 'Il manque', '4 200 € · 35 %'],
            ['goal', 'is-budget', 'Objectif · 12 000 €', 'nov. 2027'],
        ], self::nodes($svg));
        self::assertSame(['part-0 saved goal', 'part-1 saved goal', 'saved goal', 'coming goal', 'missing goal'], self::ribbons($svg));
        self::assertSame(
            'Objectif Apport <b>. Livret A : 5 000 € ; LDDS <i> : 1 600 € ; Déjà épargné : 6 600 € · 55 % ; À votre rythme : +1 200 € · 10 % ; Il manque : 4 200 € · 35 % ; Objectif · 12 000 € : nov. 2027.',
            self::plain((string) $svg['aria-label']),
        );
        self::assertSame('img', (string) $svg['role']);
    }

    /** On a phone the accounts are left out (the details of the goal list them), and the target is an amount alone. */
    public function testThePhoneDrawingStartsWithWhatIsSaved(): void
    {
        $svg = self::render(GoalFixtures::progress(600_000, 660_000), GoalFixtures::parts(['Livret A' => 660_000]), 'is-narrow');

        self::assertSame(['Déjà épargné', 'À votre rythme', 'Il manque', '12 000 €'], array_column(self::nodes($svg), 2));
        self::assertStringStartsWith('0 0 340 ', (string) $svg['viewBox']);
        self::assertStringContainsString('Livret A : 6 600 €', self::plain((string) $svg['aria-label']), 'told to screen readers on both');
    }

    public function testAPaceThatIsMoreThanEnoughLeavesSomethingOver(): void
    {
        // 9 600 € saved, 600 € a month for a year: 4 800 € beyond the target.
        $svg = self::render(GoalFixtures::progress(600_000, 960_000));

        self::assertSame([
            ['saved goal', 'is-savings', 'Déjà épargné', '9 600 €'],
            ['coming goal', 'is-needs', 'À votre rythme', '+7 200 €'],
            ['goal', 'is-budget', 'Objectif · 12 000 €', 'nov. 2027'],
            ['spare', 'is-available', 'En plus', '4 800 €'],
        ], self::nodes($svg), 'no share of the target beyond it');
        self::assertSame(['saved goal', 'coming goal', 'spare'], self::ribbons($svg));
    }

    public function testAGoalReachedKeepsItsSurplusApart(): void
    {
        $reached = GoalFixtures::progress(600_000, 1_200_000);
        self::assertSame([['Déjà épargné', '12 000 € · 100 %'], ['Objectif · 12 000 €', 'nov. 2027']], array_map(static fn(array $node): array => [$node[2], $node[3]], self::nodes(self::render($reached))));

        $beyond = self::render(GoalFixtures::progress(600_000, 1_500_000));
        self::assertSame(['Déjà épargné', 'Objectif · 12 000 €', 'En plus'], array_column(self::nodes($beyond), 2));
        self::assertSame(['saved goal', 'spare'], self::ribbons($beyond));
    }

    public function testAmountsThatWouldReadZeroAreLeftOut(): void
    {
        // Four cents short of the target at this pace.
        $svg = self::render(GoalFixtures::progress(600_000, 800_000), GoalFixtures::parts(['Livret A' => 799_960, 'Compte <vide>' => 40]));

        self::assertSame(['Livret A', 'Déjà épargné', 'À votre rythme', 'Objectif · 12 000 €'], array_column(self::nodes($svg), 2));
        self::assertSame(['Il manque', 'Objectif · 12 000 €'], array_column(self::nodes(self::render(GoalFixtures::progress(0, 0))), 2), 'nothing saved yet');
    }

    public function testTheSmallestAccountsAreBroughtTogether(): void
    {
        $six = ['A' => 300_000, 'B' => 200_000, 'C' => 60_000, 'D' => 50_000, 'E' => 30_000, 'F' => 20_000];
        self::assertSame(['A', 'B', 'C', 'D', 'E', 'F'], array_slice(array_column(self::nodes(self::render(GoalFixtures::progress(600_000, 660_000), GoalFixtures::parts($six))), 2), 0, 6));

        $eight = ['A' => 300_000, 'B' => 200_000, 'C' => 60_000, 'D' => 50_000, 'E' => 30_000, 'F' => 10_000, 'G' => 6_000, 'H' => 4_000];
        $nodes = self::nodes(self::render(GoalFixtures::progress(600_000, 660_000), GoalFixtures::parts($eight)));
        self::assertSame(['Autres comptes', '200 €'], [$nodes[5][2], $nodes[5][3]]);
        self::assertSame('Déjà épargné', $nodes[6][2]);
    }

    public function testALoanHasNoPlaceInAFlow(): void
    {
        $svg = self::render(GoalFixtures::progress(600_000, 660_000), GoalFixtures::parts(['Appartement' => 1_660_000, 'Crédit' => -1_000_000]));

        self::assertSame(['Déjà épargné', 'À votre rythme', 'Il manque', 'Objectif · 12 000 €'], array_column(self::nodes($svg), 2));
        self::assertSame('', (new GoalFlowSvg(new IdentityTranslator()))->render(self::overview(GoalFixtures::progress(600_000, -1), [])), 'more owed than owned: no drawing');
    }

    public function testAGoalOnTheNetWorthShowsItsLevels(): void
    {
        $nodes = self::nodes(self::render(GoalFixtures::progress(600_000, 660_000), [new GoalPart(Level::Precaution, 660_000)]));

        self::assertSame(['Épargne de précaution', '6 600 €'], [$nodes[0][2], $nodes[0][3]]);
    }

    /** @param list<GoalPart> $parts */
    private static function overview(GoalProgress $progress, array $parts): GoalOverview
    {
        return new GoalOverview($progress, $parts, [], []);
    }

    /** @param list<GoalPart> $parts */
    private static function render(GoalProgress $progress, array $parts = [], string $class = 'is-wide'): \SimpleXMLElement
    {
        $html = (new GoalFlowSvg(new IdentityTranslator()))->render(self::overview($progress, $parts));
        self::assertStringNotContainsString('style=', $html, 'no inline style (CSP)');
        foreach (new \SimpleXMLElement("<figure>$html</figure>") as $svg) {
            if (str_contains((string) $svg['class'], $class)) {
                return $svg;
            }
        }
        self::fail("No drawing $class");
    }

    /** @return list<array{string, string, string, string}> keys, colour, name and detail of each node */
    private static function nodes(\SimpleXMLElement $svg): array
    {
        $texts = array_chunk(array_map(static fn(\SimpleXMLElement $line): string => self::plain((string) $line), $svg->xpath('g[@class="sankey-label"]/text/tspan') ?? []), 2);

        return array_map(static fn(\SimpleXMLElement $node, array $text): array => [
            (string) $node['data-part'],
            explode(' ', (string) $node['class'])[1],
            $text[0],
            $text[1] ?? '',
        ], $svg->xpath('g[@class="sankey-nodes"]/rect') ?? [], $texts);
    }

    /** @return list<string> */
    private static function ribbons(\SimpleXMLElement $svg): array
    {
        return array_values(array_map(static fn(\SimpleXMLElement $path): string => (string) $path['data-part'], $svg->xpath('g[@class="sankey-links"]/path') ?? []));
    }

    /** Text with the no-break spaces of the amounts as plain ones. */
    private static function plain(string $text): string
    {
        return str_replace(["\u{202F}", "\u{A0}"], ' ', $text);
    }
}
