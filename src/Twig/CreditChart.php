<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Domain\Money;
use Patrimeter\Domain\Simulation\CreditResult;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The net worth while a credit runs, for its chart (credit.js, Chart.js) and the table under it: the month before the
 * purchase, the purchase, then the end of each year of the credit (the last point is the last payment), with the
 * purchase and without it, the capital still owed and the value of the thing when its change is given. Amounts in
 * cents, words in the language of the page.
 */
final class CreditChart
{
    public function __construct(private readonly TranslatorInterface $translator) {}

    /**
     * @return array{locale: string, labels: list<string>, titles: list<string>, wealth: list<int>, without: list<int>, owed: list<?int>, value: ?list<?int>, names: array<string, string>, summary: string}
     */
    public function data(CreditResult $result, string $locale): array
    {
        $today = $result->situation->netWorth;
        $chart = ['labels' => [$this->translator->trans('Avant')], 'titles' => [$this->translator->trans('Avant l\'achat')], 'wealth' => [$today], 'without' => [$today], 'owed' => [null], 'value' => [null]];
        foreach ($result->years() as $point) {
            $chart['labels'][] = $this->when($point['month'], 'Achat', '%count% an|%count% ans', '%count% mois|%count% mois');
            $chart['titles'][] = $this->when($point['month'], 'À l\'achat', 'Après %count% an|Après %count% ans', 'Après %count% mois|Après %count% mois');
            $chart['wealth'][] = $point['wealth'];
            $chart['without'][] = $point['without'];
            $chart['owed'][] = $point['owed'];
            $chart['value'][] = $point['value'];
        }
        $timeline = $result->timeline();
        $end = $timeline[array_key_last($timeline)];
        $summary = $this->translator->trans('Patrimoine net à la dernière mensualité : %with% avec l\'achat, %without% sans l\'achat en épargnant les mensualités.', [
            '%with%' => Money::formatRounded($end['wealth'], $locale),
            '%without%' => Money::formatRounded($end['without'], $locale),
        ]);
        if ($end['value'] !== null) {
            $summary .= ' ' . $this->translator->trans('L\'objet vaudrait alors %amount%.', ['%amount%' => Money::formatRounded($end['value'], $locale)]);
        }

        return [
            'locale' => $locale,
            'labels' => $chart['labels'],
            'titles' => $chart['titles'],
            'wealth' => $chart['wealth'],
            'without' => $chart['without'],
            'owed' => $chart['owed'],
            'value' => $result->purchase->valueChange === null ? null : $chart['value'],
            'names' => [
                'wealth' => $this->translator->trans('Avec l\'achat'),
                'without' => $this->translator->trans('Sans l\'achat'),
                'owed' => $this->translator->trans('Reste à rembourser'),
                'value' => $this->translator->trans('Valeur de l\'objet'),
                'cost' => $this->translator->trans('Ce que l\'achat vous coûte'),
                'gain' => $this->translator->trans('Ce que l\'achat vous rapporte'),
            ],
            'summary' => $summary,
        ];
    }

    /** A point named by the time since the purchase: the purchase itself, whole years, or months for the last one. */
    private function when(int $month, string $purchase, string $years, string $months): string
    {
        return match (true) {
            $month === 0 => $this->translator->trans($purchase),
            $month % 12 === 0 => $this->translator->trans($years, ['%count%' => intdiv($month, 12)]),
            default => $this->translator->trans($months, ['%count%' => $month]),
        };
    }
}
