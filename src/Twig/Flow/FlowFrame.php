<?php

declare(strict_types=1);

namespace Patrimeter\Twig\Flow;

/**
 * Size of a flow diagram, in the units of its viewBox. The figures of a drawing shrink with it: a page draws its flow
 * twice, for a computer and, with fewer columns, for a phone, where a unit is about a pixel. The style sheet shows the
 * one made for the screen.
 */
final readonly class FlowFrame
{
    /**
     * @param list<float> $columns abscissa of the nodes of each column
     * @param float       $height  height of the largest column, at least
     */
    private function __construct(
        public string $class,
        public float $width,
        public array $columns,
        public float $height,
    ) {}

    /** @param list<float> $columns */
    public static function wide(array $columns, float $height = 220.0): self
    {
        return new self('is-wide', 880.0, $columns, $height);
    }

    /** @param list<float> $columns */
    public static function narrow(array $columns, float $height = 200.0): self
    {
        return new self('is-narrow', 340.0, $columns, $height);
    }
}
