<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

/**
 * Frame of a chart of the Simulation pages or of the curve of the net worth, in the units of its viewBox: the area of
 * its data, between an axis on the left, for the amounts, and one at the bottom. The figures of a drawing shrink with
 * it: each chart is drawn twice, for a computer and, half as wide, for a phone; the style sheet shows the one made for
 * the screen (.is-wide, .is-narrow).
 */
final readonly class ChartFrame
{
    /** Room below the axis, for the marks and the labels. */
    private const float FOOT = 46.0;
    /** Room below the axis of a curve, for its dates alone. */
    private const float CURVE_FOOT = 28.0;

    private function __construct(
        private string $class,
        private float $width,
        public float $left,
        public float $right,
        public float $top,
        public float $bottom,
    ) {}

    /** @param \Closure(self): list<string> $draw elements of the drawing, in the frame given */
    public static function render(string $class, string $label, \Closure $draw): string
    {
        return self::svg($class, $label, $draw, self::FOOT, new self('is-wide', 760.0, 86.0, 750.0, 16.0, 250.0), new self('is-narrow', 360.0, 78.0, 354.0, 16.0, 194.0));
    }

    /**
     * Curve whose lines are named at their right end, and read by a script, which finds the area of the data in
     * data-frame (left, right, top, bottom).
     *
     * @param \Closure(self): list<string> $draw elements of the drawing, in the frame given
     * @param float                        $head room above the area of the data, for the marks of what happened
     */
    public static function curve(string $class, string $label, \Closure $draw, float $head = 0.0): string
    {
        return self::svg($class, $label, $draw, self::CURVE_FOOT, new self('is-wide', 760.0, 62.0, 664.0, $head + 14.0, $head + 264.0), new self('is-narrow', 360.0, 56.0, 298.0, $head + 14.0, $head + 214.0));
    }

    /** @param \Closure(self): list<string> $draw */
    private static function svg(string $class, string $label, \Closure $draw, float $foot, self ...$frames): string
    {
        return implode('', array_map(static fn(self $frame): string => sprintf(
            '<svg class="%s %s" viewBox="0 0 %d %d" role="img" aria-label="%s"%s>%s</svg>',
            $class,
            $frame->class,
            $frame->width,
            $frame->bottom + $foot,
            self::escape($label),
            $foot === self::CURVE_FOOT ? sprintf(' data-frame="%d %d %d %d"', $frame->left, $frame->right, $frame->top, $frame->bottom) : '',
            implode('', $draw($frame)),
        ), $frames));
    }

    public function isWide(): bool
    {
        return $this->class === 'is-wide';
    }

    /** Abscissa of a point, the first on the left and the last ($last) on the right. */
    public function x(int $index, int $last): float
    {
        return $this->left + ($this->right - $this->left) * (float) $index / (float) max(1, $last);
    }

    /** Ordinate of an amount, zero on the axis and $highest at the top. */
    public function y(int $cents, int $highest): float
    {
        return $this->bottom - ($this->bottom - $this->top) * (float) max(0, $cents) / (float) max(1, $highest);
    }

    /** Horizontal line across the area of the data. */
    public function line(string $class, float $y, string $part = ''): string
    {
        return sprintf('<line class="%s"%s x1="%.1f" y1="%.1f" x2="%.1f" y2="%4$.1f"/>', $class, $part === '' ? '' : " data-part=\"$part\"", $this->left, $y, $this->right);
    }

    /** Amount written on the left of the area, at the height of its line. */
    public function amount(float $y, string $amount): string
    {
        return self::text($this->left - 6.0, $y + 4.0, 'sim-label is-end', $amount);
    }

    public static function text(float $x, float $y, string $class, string $text): string
    {
        return sprintf('<text class="%s" x="%.1f" y="%.1f">%s</text>', $class, $x, $y, self::escape($text));
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
