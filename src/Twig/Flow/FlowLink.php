<?php

declare(strict_types=1);

namespace Patrimeter\Twig\Flow;

/** A ribbon of a flow diagram, from a node to another of a column further right, as thick as its amount. */
final readonly class FlowLink
{
    /**
     * @param string $from   key of a node
     * @param string $to     key of a node
     * @param string $colour class that gives its colour, as for a node
     * @param string $part   keys of what it belongs to, as for a node
     */
    public function __construct(
        public string $from,
        public string $to,
        public int $value,
        public string $colour,
        public string $part,
    ) {}
}
