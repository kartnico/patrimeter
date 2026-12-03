<?php

declare(strict_types=1);

namespace Patrimeter\Application\Projection;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Money;
use Patrimeter\Domain\Projection\OneOffEvent;
use Patrimeter\Domain\Projection\Pension;
use Patrimeter\Domain\Projection\ProjectionAssumptions;
use Patrimeter\Domain\Projection\ProjectionScenario;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * Long-term assumptions sent by the page (sliders, in the body of a POST): horizon in years, monthly saving in whole
 * euros, yearly return of each level, inflation and withdrawal rate in percent (half points), the retirement pension of
 * each adult (age of departure, net amount a month in whole euros, both empty: none), the one-off events (name, year,
 * signed amount in whole euros, level; an empty row is ignored), and the name under which to save them. A slider out
 * of its bounds (forged request) is brought back within them; a pension or an event that is not valid is left out of
 * the results and refuses the save.
 */
final class ProjectionForm
{
    /** @var array<string, TranslatableInterface> */
    public array $errors = [];

    private function __construct(
        public readonly ProjectionAssumptions $assumptions,
        public readonly string $name,
    ) {}

    public static function fromRequest(Request $request, ProjectionAssumptions $defaults): self
    {
        $input = $request->request;
        $returns = [];
        foreach (ProjectionAssumptions::levels() as $level) {
            $returns[$level->value] = self::rate($input->getString('r_' . $level->value), ProjectionAssumptions::RETURN_MIN, ProjectionAssumptions::RETURN_MAX, $defaults->return($level));
        }
        $saving = filter_var($input->getString('epargne'), FILTER_VALIDATE_INT);
        $horizon = filter_var($input->getString('horizon'), FILTER_VALIDATE_INT);
        $errors = [];
        $pensions = $input->has('pension_age') ? self::pensions($input->all('pension_age'), $input->all('pension'), $errors) : $defaults->pensions;
        $events = $input->has('evt_annee') ? self::events($input->all('evt_nom'), $input->all('evt_annee'), $input->all('evt_montant'), $input->all('evt_niveau'), $errors) : $defaults->events;

        $form = new self(new ProjectionAssumptions(
            is_int($horizon) ? max(ProjectionAssumptions::HORIZON_MIN, min(ProjectionAssumptions::HORIZON_MAX, $horizon)) : $defaults->horizon,
            is_int($saving) ? max(0, min(ProjectionAssumptions::SAVING_MAX, $saving * 100)) : $defaults->monthlySaving,
            $returns,
            self::rate($input->getString('inflation'), 0, ProjectionAssumptions::INFLATION_MAX, $defaults->inflation),
            self::rate($input->getString('retrait'), ProjectionAssumptions::WITHDRAWAL_MIN, ProjectionAssumptions::WITHDRAWAL_MAX, $defaults->withdrawalRate),
            $pensions,
            $events,
        ), trim($input->getString('nom')));
        $form->errors = $errors;

        return $form;
    }

    /**
     * @param array<mixed>                         $ages
     * @param array<mixed>                         $amounts
     * @param array<string, TranslatableInterface> $errors
     *
     * @return list<Pension>
     */
    private static function pensions(array $ages, array $amounts, array &$errors): array
    {
        $pensions = [];
        foreach ([Household::FIRST_ADULT, Household::SECOND_ADULT] as $adult) {
            $age = trim(self::text($ages, $adult));
            $amount = str_replace([' ', "\u{a0}", "\u{202f}"], '', self::text($amounts, $adult));
            if ($age === '' && $amount === '') {
                continue;
            }
            $years = filter_var($age, FILTER_VALIDATE_INT, ['options' => ['min_range' => Pension::MIN_AGE, 'max_range' => Pension::MAX_AGE]]);
            $euros = filter_var($amount, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => intdiv(Pension::MAX_CENTS, 100)]]);
            if (!is_int($years) || !is_int($euros)) {
                $errors["pension.$adult"] = t('Indiquez un âge de départ de 50 à 75 ans et une pension nette en euros par mois.');
                continue;
            }
            $pensions[] = new Pension($adult, $years, $euros * 100);
        }

        return $pensions;
    }

    /**
     * @param array<mixed>                         $names
     * @param array<mixed>                         $years
     * @param array<mixed>                         $amounts
     * @param array<mixed>                         $levels
     * @param array<string, TranslatableInterface> $errors
     *
     * @return list<OneOffEvent>
     */
    private static function events(array $names, array $years, array $amounts, array $levels, array &$errors): array
    {
        $events = [];
        foreach (array_keys($years) as $row) {
            $name = trim(self::text($names, $row));
            $year = trim(self::text($years, $row));
            $amount = str_replace([' ', "\u{a0}", "\u{202f}", '+'], '', self::text($amounts, $row));
            if ($name === '' && $year === '' && $amount === '') {
                continue;
            }
            $level = Level::tryFrom(self::text($levels, $row));
            $cents = filter_var($amount, FILTER_VALIDATE_INT, ['options' => ['min_range' => -intdiv(Money::MAX_CENTS, 100), 'max_range' => intdiv(Money::MAX_CENTS, 100)]]);
            $when = filter_var($year, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 2999]]);
            try {
                if (!is_int($cents) || !is_int($when) || $level === null || count($events) >= ProjectionAssumptions::MAX_EVENTS) {
                    throw new \InvalidArgumentException('Événement invalide.');
                }
                $events[] = new OneOffEvent($name, $when, $cents * 100, $level);
            } catch (\InvalidArgumentException) {
                $errors["event.$row"] = t('Indiquez un nom, une année, un montant non nul en euros (négatif pour une dépense) et un niveau autre que la résidence principale.');
            }
        }

        return $events;
    }

    /** The assumptions under their name, or null (with the error) if the name is not valid. */
    public function scenario(int $id): ?ProjectionScenario
    {
        if (!ProjectionScenario::isValidName($this->name)) {
            $this->errors['nom'] = t('Indiquez un nom de 1 à 60 caractères.');
        }
        if ($this->errors !== []) {
            return null;
        }

        return new ProjectionScenario($id, $this->name, $this->assumptions);
    }

    /** @param array<mixed> $values */
    private static function text(array $values, int|string $key): string
    {
        return isset($values[$key]) && is_string($values[$key]) ? $values[$key] : '';
    }

    /** Percentage of a slider ("2.5") in basis points, by half points, within the bounds; $default if not a number. */
    private static function rate(string $input, int $min, int $max, int $default): int
    {
        if (!is_numeric($input)) {
            return $default;
        }
        $points = (int) round((float) $input * 2.0) * 50;

        return max($min, min($max, $points));
    }
}
