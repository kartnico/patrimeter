<?php

declare(strict_types=1);

namespace Patrimeter\Application\Simulation;

use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomePeriod;

/**
 * Settings of a scenario as the form carries them: in the address of the page (GET, a scenario can be reloaded or
 * shared) or in the body of a save (POST). Amounts in whole euros, as the sliders move them. A value out of range is
 * brought back within it rather than refused: the form only offers values within range, and a hand-written address
 * still gets a result. Only the name of a scenario to save is checked, and its error shown.
 *
 * Fields: adulte (1 or 2), revenu and duree (first period), revenu2 and duree2 (second period, none at 0 months),
 * ensuite (income after the periods), epargne (1: savings paused), envies (cut of the wants, in percent), nom.
 */
final class ScenarioForm
{
    /** Name of a field always sent by the form: its presence tells a submitted form from a plain link. */
    private const string MARKER = 'revenu';
    private const int MAX_EUROS = IncomeLossScenario::MAX_MONTHLY_CENTS / 100;

    /** @param array<string, string> $errors field => message (translation key) */
    private function __construct(
        public readonly IncomeLossScenario $scenario,
        /** Name typed, shown again as is. */
        public readonly string $name,
        public readonly array $errors = [],
    ) {}

    /**
     * Settings read from the request; those it does not carry come from $base (the scenario shown).
     *
     * @param array<mixed> $input
     */
    public static function read(array $input, HouseholdSituation $situation, IncomeLossScenario $base, bool $named = false): self
    {
        $name = trim(self::text($input, 'nom'));
        $errors = $named && preg_match(IncomeLossScenario::NAME_PATTERN, $name) !== 1
            ? ['nom' => 'Donnez un nom au scénario, de 60 caractères au plus.']
            : [];
        if (!array_key_exists(self::MARKER, $input)) {
            return new self($base, $name, $errors);
        }
        // An adult outside the household (a hand-written address) falls back on the one of the scenario shown.
        $adult = self::integer($input, 'adulte', $base->adult, 0, 9);
        if (!$situation->hasAdult($adult)) {
            $adult = $base->adult;
        }
        $months = self::integer($input, 'duree', $base->firstPeriod()->months, 1, IncomeLossScenario::HORIZON_MONTHS);
        $periods = [new IncomePeriod(self::cents($input, 'revenu', $base->firstPeriod()->monthlyCents), $months)];
        $second = self::integer($input, 'duree2', $base->secondPeriod()->months ?? 0, 0, IncomeLossScenario::HORIZON_MONTHS - $months);
        if ($second > 0) {
            $periods[] = new IncomePeriod(self::cents($input, 'revenu2', $base->secondPeriod()->monthlyCents ?? 0), $second);
        }
        $scenario = new IncomeLossScenario(
            $base->id,
            $errors === [] && $named ? $name : $base->name,
            $adult,
            $periods,
            self::cents($input, 'ensuite', $base->afterCents),
            self::text($input, 'epargne') === '1',
            self::integer($input, 'envies', $base->wantsCutPercent, 0, 100),
        );

        return new self($scenario, $name, $errors);
    }

    /** The form came back with an error to show. */
    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /**
     * Fields of the form for a scenario: those of a link to it, and the hidden fields of a save.
     *
     * @return array<string, string>
     */
    public static function fields(IncomeLossScenario $scenario): array
    {
        $second = $scenario->secondPeriod();

        return [
            'adulte' => (string) $scenario->adult,
            'revenu' => (string) intdiv($scenario->firstPeriod()->monthlyCents, 100),
            'duree' => (string) $scenario->firstPeriod()->months,
            'revenu2' => (string) intdiv($second->monthlyCents ?? 0, 100),
            'duree2' => (string) ($second->months ?? 0),
            'ensuite' => (string) intdiv($scenario->afterCents, 100),
            'epargne' => $scenario->pauseSavings ? '1' : '0',
            'envies' => (string) $scenario->wantsCutPercent,
        ];
    }

    /**
     * Highest value of the income sliders for this adult: half as much again as their income today, rounded up to
     * €500, at least €3,000, and never below a value already chosen.
     */
    public static function sliderMax(HouseholdSituation $situation, IncomeLossScenario $scenario): int
    {
        $today = intdiv($situation->income($scenario->adult), 100);
        // Half as much again, rounded up to €500: ceil(1.5 × today / 500) × 500, in whole numbers.
        $max = max(3_000, intdiv($today * 3 + 999, 1_000) * 500);
        foreach ([$scenario->afterCents, ...array_map(static fn(IncomePeriod $period): int => $period->monthlyCents, $scenario->periods)] as $cents) {
            $max = max($max, intdiv($cents + 99, 100));
        }

        return min($max, self::MAX_EUROS);
    }

    /** @param array<mixed> $input */
    private static function text(array $input, string $field): string
    {
        return isset($input[$field]) && is_string($input[$field]) ? $input[$field] : '';
    }

    /** @param array<mixed> $input */
    private static function integer(array $input, string $field, int $default, int $min, int $max): int
    {
        $value = trim(self::text($input, $field));

        return max($min, min($max, ctype_digit($value) && strlen($value) <= 9 ? (int) $value : $default));
    }

    /**
     * Whole euros of the field, in cents.
     *
     * @param array<mixed> $input
     */
    private static function cents(array $input, string $field, int $default): int
    {
        return self::integer($input, $field, intdiv($default, 100), 0, self::MAX_EUROS) * 100;
    }
}
