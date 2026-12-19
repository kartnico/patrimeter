<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Simulation\CreditResult;
use Patrimeter\Domain\Simulation\SimulationResult;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Drawings of the Simulation page (SimulationSvg) and the data of its credit chart (CreditChart), in the language of the page. */
final class SimulationExtension extends AbstractExtension
{
    public function __construct(
        private readonly SimulationSvg $svg,
        private readonly CreditChart $credit,
        private readonly RequestStack $requests,
    ) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('simulation_chart', fn(SimulationResult $result): string => $this->svg->chart($result, $this->requests->getCurrentRequest()?->getLocale() ?? 'fr'), ['is_safe' => ['html']]),
            new TwigFunction('simulation_strip', $this->svg->strip(...), ['is_safe' => ['html']]),
            new TwigFunction('credit_chart', fn(CreditResult $result): array => $this->credit->data($result, $this->requests->getCurrentRequest()?->getLocale() ?? 'fr')),
        ];
    }
}
