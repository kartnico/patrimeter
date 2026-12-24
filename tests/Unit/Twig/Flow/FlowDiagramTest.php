<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig\Flow;

use Patrimeter\Twig\Flow\FlowDiagram;
use Patrimeter\Twig\Flow\FlowFrame;
use Patrimeter\Twig\Flow\FlowLink;
use Patrimeter\Twig\Flow\FlowNode;
use PHPUnit\Framework\TestCase;

/** Flow diagram in SVG: thickness of the ribbons, room for every label, whatever the amounts and the names. */
final class FlowDiagramTest extends TestCase
{
    public function testARibbonIsAsThickAsItsAmountAndTheRibbonsOfANodeFillIt(): void
    {
        $svg = self::drawing([
            'a' => new FlowNode(0, 'A', '300 €', 30_000, 'is-savings', 'a'),
            'b' => new FlowNode(0, 'B', '100 €', 10_000, 'is-wants', 'b'),
            'all' => new FlowNode(1, 'Tout', '400 €', 40_000, 'is-budget', 'all'),
        ], [new FlowLink('a', 'all', 30_000, 'is-savings', 'a'), new FlowLink('b', 'all', 10_000, 'is-wants', 'b')]);

        [$first, $second] = array_map(self::ribbon(...), $svg->xpath('//path') ?? []);
        self::assertEqualsWithDelta(150.0, $first['height'], 0.2);
        self::assertEqualsWithDelta(50.0, $second['height'], 0.2);
        $all = self::node($svg, 2);
        self::assertEqualsWithDelta(200.0, $all['height'], 0.1, 'the height of the frame');
        // Arrivals stacked from the top of the node, in the order of the links: two neighbours share their edge.
        self::assertEqualsWithDelta($all['y'], $first['y'], 0.1);
        self::assertEqualsWithDelta($all['y'] + 150.0, $second['y'], 0.1);
        // A column that fills less of the drawing is centred.
        self::assertEqualsWithDelta(self::height($svg) / 2.0, $all['y'] + $all['height'] / 2.0, 0.6);
    }

    /** Twelve tiny amounts beside a large one: each label keeps its own place, all of them inside the drawing. */
    public function testLabelsNeverOverlapNorLeaveTheDrawing(): void
    {
        $nodes = ['all' => new FlowNode(0, 'Tout', '1 000 €', 100_012, 'is-budget', 'all', above: true), 'big' => new FlowNode(1, 'Grand', '1 000 €', 100_000, 'is-needs', 'big')];
        $links = [new FlowLink('all', 'big', 100_000, 'is-needs', 'big')];
        for ($i = 1; $i <= 12; ++$i) {
            $nodes["small-$i"] = new FlowNode(1, "Un nom beaucoup trop long pour sa place $i", '1 234 567 890 123 €', 1, 'is-wants', "small-$i");
            $links[] = new FlowLink('all', "small-$i", 1, 'is-wants', "small-$i");
        }
        $svg = self::drawing($nodes, $links);

        $bottom = 0.0;
        foreach ($svg->xpath('//g[@class="sankey-label"]/rect') ?? [] as $index => $box) {
            [$x, $y, $width, $height] = [(float) $box['x'], (float) $box['y'], (float) $box['width'], (float) $box['height']];
            self::assertGreaterThanOrEqual(0.0, $x);
            self::assertLessThanOrEqual(340.0, $x + $width);
            self::assertGreaterThanOrEqual(0.0, $y);
            self::assertLessThanOrEqual(self::height($svg), $y + $height);
            if ($index > 0) {
                self::assertGreaterThan($bottom, $y, 'under the previous label');
                $bottom = $y + $height;
            }
        }
        self::assertStringEndsWith('…', (string) ($svg->xpath('//tspan[@class="sankey-name"]')[2] ?? ''));
        self::assertSame('Un nom beaucoup trop long pour sa place 1 · 1 234 567 890 123 €', (string) ($svg->xpath('//title')[2] ?? ''), 'in full under the pointer');
        self::assertEqualsWithDelta(1.5, self::ribbon(($svg->xpath('//path') ?? [])[1])['height'], 0.1, 'the smallest ribbon stays visible');
    }

    public function testAnAmountIsNeverShortenedAndTextsAreEscaped(): void
    {
        $svg = self::drawing(['a' => new FlowNode(1, '100 000 000 €', '<b>déc. 2046</b>', 1, 'is-budget', 'target', whole: true)], [], '«"<i>»');

        self::assertSame(['100 000 000 €', '<b>déc. 2046</b>'], array_map(strval(...), $svg->xpath('//tspan') ?? []));
        self::assertSame('«"<i>»', (string) $svg['aria-label']);
        self::assertStringNotContainsString('style=', (string) $svg->asXML(), 'no inline style (CSP)');
    }

    /**
     * @param non-empty-array<string, FlowNode> $nodes
     * @param list<FlowLink>                    $links
     */
    private static function drawing(array $nodes, array $links, string $label = 'Flux'): \SimpleXMLElement
    {
        $svg = simplexml_load_string((new FlowDiagram($nodes, $links))->render(FlowFrame::narrow([0.0, 200.0]), $label));
        self::assertInstanceOf(\SimpleXMLElement::class, $svg, 'well-formed');

        return $svg;
    }

    private static function height(\SimpleXMLElement $svg): float
    {
        return (float) explode(' ', (string) $svg['viewBox'])[3];
    }

    /** @return array{y: float, height: float} */
    private static function node(\SimpleXMLElement $svg, int $index): array
    {
        $rect = ($svg->xpath('//rect[contains(@class, "sankey-node")]') ?? [])[$index];

        return ['y' => (float) $rect['y'], 'height' => (float) $rect['height']];
    }

    /** @return array{y: float, height: float} where a ribbon ends: the top of its right edge, and its height there */
    private static function ribbon(\SimpleXMLElement $path): array
    {
        self::assertSame(1, preg_match('/^M[\d. ]+C[\d.]+ [\d.]+ [\d.]+ [\d.]+ [\d.]+ ([\d.]+)V([\d.]+)C[\d. ]+Z$/', (string) $path['d'], $edge));

        return ['y' => (float) $edge[1], 'height' => (float) $edge[2] - (float) $edge[1]];
    }
}
