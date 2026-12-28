<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/**
 * Ready-made scenarios, about the adult who earns the most: a quick view of the household's resilience before
 * writing one's own. Their amounts follow that adult's income in the budget; they pause the savings and keep the
 * wants whole, so that the levers show what is left to decide.
 */
enum ScenarioPreset: string
{
    /** Sick leave, part-time: 60 % of the income for a year. */
    case ReducedYear = 'baisse-un-an';
    /** Job loss: 60 % of the income for 18 months, then nothing for 6 months, then the same income again. */
    case JobLoss = 'perte-emploi';
    /** No income at all from that adult, for the whole horizon. */
    case NoIncome = 'plus-de-revenu';

    /** Name shown (translation key, with %name% or %of_name% for the adult's first name). */
    public function label(): string
    {
        return match ($this) {
            self::ReducedYear => 'Revenu %of_name% réduit de 40 % pendant un an',
            self::JobLoss => 'Perte d\'emploi %of_name% : 60 % du revenu pendant 18 mois, puis rien pendant 6 mois',
            self::NoIncome => 'Plus aucun revenu pour %name%',
        };
    }

    public function scenario(HouseholdSituation $situation): IncomeLossScenario
    {
        $adult = $situation->mainEarner();
        // In whole euros, rounded, as the form carries them: what the sliders show is exactly what is computed and saved.
        $euros = intdiv(min($situation->income($adult), IncomeLossScenario::MAX_MONTHLY_CENTS) + 50, 100);
        $income = $euros * 100;
        $reduced = intdiv($euros * 60 + 50, 100) * 100;
        [$periods, $after] = match ($this) {
            self::ReducedYear => [[new IncomePeriod($reduced, 12)], $income],
            self::JobLoss => [[new IncomePeriod($reduced, 18), new IncomePeriod(0, 6)], $income],
            self::NoIncome => [[new IncomePeriod(0, IncomeLossScenario::HORIZON_MONTHS)], 0],
        };

        return new IncomeLossScenario(0, '', $adult, $periods, $after, true, 0);
    }
}
