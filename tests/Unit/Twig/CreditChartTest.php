<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Simulation\CreditResult;
use Patrimeter\Domain\Simulation\HouseholdSituation;
use Patrimeter\Domain\Simulation\Purchase;
use Patrimeter\Twig\CreditChart;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/** The points of the credit chart and of its table: before the purchase, at the purchase, then year after year. */
final class CreditChartTest extends TestCase
{
    public function testThePointsAreNamedByTheTimeSinceThePurchase(): void
    {
        // A fridge of €1,500 with €300 down, over 30 months at 5 %, that keeps no value; €20,000 of net worth today.
        $situation = new HouseholdSituation(Month::fromString('2026-11'), [Household::FIRST_ADULT => 'Camille'], [Household::FIRST_ADULT => 2_000_00], 0, 1_200_00, 300_00, 200_00, 5_000_00, 0, 0, 0, netWorth: 20_000_00);
        $data = (new CreditChart(new IdentityTranslator()))->data(new CreditResult(new Purchase(1_500_00, 300_00, 30, 500), $situation), 'fr');

        self::assertSame(['Avant', 'Achat', '1 an', '2 ans', '30 mois'], $data['labels']);
        self::assertSame(["Avant l'achat", "À l'achat", 'Après 1 an', 'Après 2 ans', 'Après 30 mois'], $data['titles']);
        self::assertSame([20_000_00, 18_500_00], array_slice($data['wealth'], 0, 2), 'the price is spent: the down payment and the loan');
        self::assertSame([20_000_00, 20_000_00], array_slice($data['without'], 0, 2));
        self::assertSame([null, 1_200_00, 0], [$data['owed'][0], $data['owed'][1], $data['owed'][4]]);
        self::assertNull($data['value'], 'its value is not followed');
        self::assertCount(5, $data['without']);
    }
}
