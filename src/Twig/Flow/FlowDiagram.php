<?php

declare(strict_types=1);

namespace Patrimeter\Twig\Flow;

/**
 * Flow diagram in SVG (Sankey diagram, without a library nor inline style: colours through CSS classes): the budget of
 * the household (BudgetSankeySvg), a savings goal (GoalFlowSvg).
 *
 * The height of a ribbon is proportional to its amount; two neighbours share their edge, so they never overlap. Each node
 * sits in the middle of a slot as high as its label, at least: two labels of a column never overlap either, however small
 * the amounts. A label, on a solid background, stands on the right of its node, over the ribbons that leave it, or above
 * it.
 */
final readonly class FlowDiagram
{
    private const float NODE = 10.0;
    /** Space between two nodes, and the least height of a slot: that of a label. */
    private const float PAD = 12.0;
    private const float SLOT = 40.0;
    /** Growth of the drawing with the labels of its fullest column, so that the ribbons keep their thickness. */
    private const float ROW = 24.0;
    /** Room at the top for a label above its node. */
    private const float HEADROOM = 24.0;
    private const float MARGIN = 2.0;
    private const float LABEL_OFFSET = 8.0;
    private const float LABEL_PADDING = 5.0;
    /** Sizes from which the width of a name, in bold, and of a detail is estimated: the server does not measure text. */
    private const float NAME = 13.8;
    private const float DETAIL = 11.5;
    /** The smallest amounts stay visible. */
    private const float THINNEST = 1.5;

    /**
     * @param non-empty-array<string, FlowNode> $nodes by key, from top to bottom in each column
     * @param list<FlowLink>                    $links in the order they leave and reach their nodes, from top to bottom
     */
    public function __construct(
        private array $nodes,
        private array $links,
    ) {}

    /** @param string $label what the drawing says, for screen readers */
    public function render(FlowFrame $frame, string $label): string
    {
        $columns = [];
        foreach ($this->nodes as $key => $node) {
            $columns[$node->column][$key] = (float) $node->value;
        }
        $fullest = max(array_map(count(...), $columns));
        $scale = max($frame->height, self::ROW * (float) $fullest) / max(1.0, ...array_map(self::sum(...), $columns));
        $slots = array_map(static fn(array $values): array => array_map(static fn(float $value): float => max(self::SLOT, $value * $scale + self::PAD), $values), $columns);
        $inner = max(array_map(self::sum(...), $slots));
        $top = array_filter($this->nodes, static fn(FlowNode $node): bool => $node->above) === [] ? self::MARGIN : self::HEADROOM;

        // Each column is centred vertically, and each node in its slot.
        $boxes = [];
        foreach ($slots as $column => $heights) {
            $y = $top + ($inner - self::sum($heights)) / 2.0;
            foreach ($heights as $key => $slot) {
                $height = $columns[$column][$key] * $scale;
                $boxes[$key] = ['y' => $y + ($slot - $height) / 2.0, 'height' => $height];
                $y += $slot;
            }
        }

        $shapes = '';
        $labels = '';
        foreach ($this->nodes as $key => $node) {
            $x = $frame->columns[$node->column];
            $shapes .= sprintf(
                '<rect class="sankey-node %s" data-part="%s" x="%.1f" y="%.1f" width="%.1f" height="%.1f"><title>%s</title></rect>',
                $node->colour,
                self::escape($node->part),
                $x,
                $boxes[$key]['y'],
                self::NODE,
                max(self::THINNEST, $boxes[$key]['height']),
                self::escape($node->name . ' · ' . $node->detail),
            );
            $labels .= $this->label($frame, $node, $x, $boxes[$key]['y'], $boxes[$key]['height']);
        }

        return sprintf(
            '<svg class="sankey %s" viewBox="0 0 %d %d" role="img" aria-label="%s"><g class="sankey-links">%s</g><g class="sankey-nodes">%s</g>%s</svg>',
            $frame->class,
            $frame->width,
            (int) ceil($top + $inner + self::MARGIN),
            self::escape($label),
            $this->ribbons($frame, $boxes, $scale),
            $shapes,
            $labels,
        );
    }

    /**
     * Ribbons: on each node, departures and arrivals are stacked in the order of the links.
     *
     * @param array<string, array{y: float, height: float}> $boxes
     */
    private function ribbons(FlowFrame $frame, array $boxes, float $scale): string
    {
        $out = [];
        $in = [];
        $svg = '';
        foreach ($this->links as $link) {
            $height = (float) $link->value * $scale;
            $x0 = $frame->columns[$this->nodes[$link->from]->column] + self::NODE;
            $x1 = $frame->columns[$this->nodes[$link->to]->column];
            $y0 = $boxes[$link->from]['y'] + ($out[$link->from] ?? 0.0);
            $y1 = $boxes[$link->to]['y'] + ($in[$link->to] ?? 0.0);
            $out[$link->from] = ($out[$link->from] ?? 0.0) + $height;
            $in[$link->to] = ($in[$link->to] ?? 0.0) + $height;
            // Its upper edge from left to right, then the same one lower, from right to left.
            $drawn = max(self::THINNEST, $height);
            $svg .= sprintf(
                '<path class="sankey-link %s" data-part="%s" d="M%.1f %.1fC%.1f %4$.1f %5$.1f %.1f %.1f %6$.1fV%.1fC%5$.1f %8$.1f %5$.1f %.1f %3$.1f %9$.1fZ"/>',
                $link->colour,
                self::escape($link->part),
                $x0,
                $y0,
                ($x0 + $x1) / 2.0,
                $y1,
                $x1,
                $y1 + $drawn,
                $y0 + $drawn,
            );
        }

        return $svg;
    }

    /** Label on a solid background, kept inside the drawing: beside its node on two lines, or above it on one. */
    private function label(FlowFrame $frame, FlowNode $node, float $x, float $y, float $height): string
    {
        $start = $x + self::NODE + self::LABEL_OFFSET;
        if ($node->above) {
            $lines = [$node->name . ' · ' . $node->detail];
            $baseline = $y - 12.0;
        } else {
            // Up to the next column, where other nodes start.
            $room = ($frame->columns[$node->column + 1] ?? $frame->width) - $start;
            $lines = [$node->whole ? $node->name : self::shortened($node->name, $room - 2.0 * self::LABEL_PADDING), $node->detail];
            $baseline = $y + $height / 2.0 - 4.0;
        }
        $width = max(self::width($lines[0], self::NAME), self::width($lines[1] ?? '', self::DETAIL)) + 2.0 * self::LABEL_PADDING;
        $left = $node->above ? $x + (self::NODE - $width) / 2.0 : $start - self::LABEL_PADDING;
        $left = max(0.5, min($left, $frame->width - $width - 0.5));
        $text = $left + self::LABEL_PADDING;

        return sprintf(
            '<g class="sankey-label" data-part="%s"><rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="4"/><text x="%.1f" y="%.1f"><tspan class="sankey-name">%s</tspan>%s</text></g>',
            self::escape($node->part),
            $left,
            $baseline - 14.0,
            $width,
            isset($lines[1]) ? 35.0 : 20.0,
            $text,
            $baseline,
            self::escape($lines[0]),
            isset($lines[1]) ? sprintf('<tspan class="sankey-detail" x="%.1f" dy="15">%s</tspan>', $text, self::escape($lines[1])) : '',
        );
    }

    /** @param array<float> $values */
    private static function sum(array $values): float
    {
        return (float) array_sum($values);
    }

    /** Name cut to the room it has; in full under the pointer. */
    private static function shortened(string $name, float $room): string
    {
        $short = $name;
        for ($length = mb_strlen($name) - 1; $length > 0 && self::width($short, self::NAME) > $room; --$length) {
            $short = rtrim(mb_substr($name, 0, $length)) . '…';
        }

        return $short;
    }

    /** Estimated width of a text, for the widest of the usual fonts: its box is a little large rather than too small. */
    private static function width(string $text, float $size): float
    {
        $narrow = (int) preg_match_all('/[\s.,:·\'’…()ijlftrI|-]/u', $text);
        $wide = (int) preg_match_all('/[mwMW%@]/u', $text);

        return $size * (0.67 * (float) (mb_strlen($text) - $narrow - $wide) + 0.4 * (float) $narrow + 1.02 * (float) $wide);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
