<?php

declare(strict_types=1);

namespace Patrimeter\Twig\Flow;

/** A node of a flow diagram: an amount in a column, with its label beside it (a name, then a line of detail). */
final readonly class FlowNode
{
    /**
     * @param string $colour class that gives its colour, one of those of the budget flows (is-income, is-savings…)
     * @param string $part   keys of what it belongs to, its own first (data-part, app.js initHighlights)
     * @param bool   $above  label on one line above the node, rather than beside it
     * @param bool   $whole  name never shortened (an amount)
     */
    public function __construct(
        public int $column,
        public string $name,
        public string $detail,
        public int $value,
        public string $colour,
        public string $part,
        public bool $above = false,
        public bool $whole = false,
    ) {}
}
