<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Application\Simulation;

use Patrimeter\Application\Simulation\ScenarioForm;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomePeriod;
use Patrimeter\Domain\Simulation\ScenarioPreset;
use PHPUnit\Framework\TestCase;

/**
 * Settings of a scenario as the form carries them, in whole euros: a scenario shown in the form and sent back is the
 * same scenario, to the cent.
 */
final class ScenarioFormTest extends TestCase
{
    /** Regression (3.10.0): the form truncated the ready-made amounts to the euro, which saved other ones. */
    public function testTheFieldsOfAReadyMadeScenarioGiveItBackExactly(): void
    {
        // €4,143.37 a month for Camille: neither its 60 % nor itself is a whole amount of euros.
        $household = new HouseholdSituation(
            Month::fromString('2026-11'),
            [Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam'],
            [Household::FIRST_ADULT => 4_143_37, Household::SECOND_ADULT => 1_600_00],
            0,
            3_100_00,
            1_100_00,
            1_600_00,
            13_500_00,
            24_000_00,
            31_000_00,
            0,
        );
        foreach (ScenarioPreset::cases() as $preset) {
            $scenario = $preset->scenario($household);
            $read = ScenarioForm::read(ScenarioForm::fields($scenario), $household, $scenario)->scenario;

            self::assertTrue($read->sameSettingsAs($scenario), $preset->value);
        }
    }

    public function testAnAmountWithCentsIsShownRoundedToTheNearestEuro(): void
    {
        $fields = ScenarioForm::fields(new IncomeLossScenario(0, '', Household::FIRST_ADULT, [new IncomePeriod(1_235_60, 12)], 2_059_40, true, 0));

        self::assertSame(['1236', '12', '2059'], [$fields['revenu'], $fields['duree'], $fields['ensuite']]);
    }
}
