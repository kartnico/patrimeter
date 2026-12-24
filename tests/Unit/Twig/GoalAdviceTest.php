<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Tests\Support\GoalFixtures;
use Patrimeter\Twig\GoalAdvice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/** What to do about a savings goal, in two sentences: one case for each situation. */
final class GoalAdviceTest extends TestCase
{
    /** @return iterable<string, array{GoalProgress, string}> */
    public static function situations(): iterable
    {
        $independence = static fn(int $target, string $month = '2046-11', ?int $return = null): SavingsGoal => GoalFixtures::goal(target: $target, targetMonth: $month, withdrawalRate: 400, assumedReturn: $return);

        yield 'reached' => [GoalFixtures::progress(600_000, 1_200_099), 'Objectif atteint : bravo !'];
        yield 'reached, and more' => [GoalFixtures::progress(600_000, 1_250_000), 'Objectif atteint : bravo ! Vous avez même 500 € de plus.'];
        yield 'date passed' => [GoalFixtures::progress(600_000, 659_950, GoalFixtures::goal(targetMonth: '2026-10')), 'Il manque encore 5 401 €. L\'échéance est passée : repoussez la date ou ajustez le montant.'];

        yield 'pace enough, months ahead' => [GoalFixtures::progress(600_000, 960_000), 'Continuez ainsi. À ce rythme, vous y serez en mars 2027, 8 mois plus tôt que prévu.'];
        yield 'pace just enough' => [GoalFixtures::progress(600_000, 810_000), 'Continuez ainsi. À ce rythme, vous y serez en novembre 2027, comme prévu.'];
        yield 'pace enough, a year and eleven months ahead' => [GoalFixtures::progress(600_000, 960_000, GoalFixtures::goal(targetMonth: '2029-02')), 'Continuez ainsi. À ce rythme, vous y serez en mars 2027, 23 mois plus tôt que prévu.'];
        yield 'pace enough, years ahead' => [GoalFixtures::progress(600_000, 960_000, GoalFixtures::goal(targetMonth: '2029-03')), 'Continuez ainsi. À ce rythme, vous y serez en mars 2027, 2 ans plus tôt que prévu.'];
        yield 'a few cents a month' => [GoalFixtures::progress(1_199_988, 1_200_000, GoalFixtures::goal(target: 1_203_000, targetMonth: '2146-11')), 'Mettez de côté 1 € par mois pour tenir la date. En ce moment, le montant ne progresse pas.'];

        yield 'the budget plans enough' => [GoalFixtures::progress(600_000, 660_000, planned: 45_000), 'Versez les 450 € par mois prévus à votre budget. L\'objectif sera tenu à temps.'];
        yield 'the budget does not plan enough' => [GoalFixtures::progress(600_000, 660_000, planned: 30_000), 'Mettez de côté 450 € par mois pour tenir la date. Votre budget en prévoit 300 € : ajoutez 150 €, ou repoussez la date.'];
        yield 'an item of the budget without an amount' => [GoalFixtures::progress(600_000, 660_000, planned: 0), 'Mettez de côté 450 € par mois pour tenir la date. À votre rythme actuel, 100 € par mois, ce serait en mai 2031.'];

        yield 'too slow' => [GoalFixtures::progress(600_000, 660_000), 'Mettez de côté 450 € par mois pour tenir la date. À votre rythme actuel, 100 € par mois, ce serait en mai 2031.'];
        yield 'effort rounded up to the euro' => [GoalFixtures::progress(600_000, 659_999), 'Mettez de côté 451 € par mois pour tenir la date. À votre rythme actuel, 100 € par mois, ce serait en juin 2031.'];
        yield 'no pace yet' => [GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(start: '2026-11')), 'Mettez de côté 450 € par mois pour tenir la date. Le rythme se mesurera à partir du mois prochain.'];
        yield 'no progress' => [GoalFixtures::progress(660_000, 660_000), 'Mettez de côté 450 € par mois pour tenir la date. En ce moment, le montant ne progresse pas.'];
        yield 'going down' => [GoalFixtures::progress(720_000, 660_000), 'Mettez de côté 450 € par mois pour tenir la date. En ce moment, le montant baisse de 100 € par mois.'];

        yield 'independence far away' => [GoalFixtures::progress(600_000, 660_000, $independence(30_000_000)), 'Le chemin est long, et c\'est normal. À votre rythme, vous aurez 10 % du capital en novembre 2046.'];
        yield 'independence far away, with a return' => [GoalFixtures::progress(600_000, 660_000, $independence(30_000_000, return: 250)), 'Le chemin est long, et c\'est normal. À votre rythme, avec 2,50 % de rendement supposé par an, vous aurez 13 % du capital en novembre 2046.'];
        yield 'independence that the return brings within reach' => [GoalFixtures::progress(600_000, 660_000, $independence(3_800_000, return: 300)), 'Avec 3 % de rendement supposé par an, vous y serez en mars 2044. Sans lui, il faudrait mettre de côté 131 € par mois.'];
        yield 'independence, no progress' => [GoalFixtures::progress(660_000, 660_000, $independence(30_000_000)), 'Le chemin est long, et c\'est normal. Chaque versement compte.'];
        yield 'independence, less than 1 % of the way' => [GoalFixtures::progress(0, 600, $independence(300_000_000)), 'Le chemin est long, et c\'est normal. Chaque versement compte.'];
        yield 'independence, no pace yet' => [GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 30_000_000, targetMonth: '2046-11', start: '2026-11', withdrawalRate: 400)), 'Le chemin est long, et c\'est normal. Chaque versement compte.'];
        yield 'independence five years away' => [GoalFixtures::progress(600_000, 660_000, $independence(1_200_000, '2031-11')), 'Continuez ainsi. À ce rythme, vous y serez en mai 2031, 6 mois plus tôt que prévu.'];
        yield 'independence, too slow, five years away' => [GoalFixtures::progress(600_000, 660_000, $independence(1_800_000, '2031-11')), 'Le chemin est long, et c\'est normal. À votre rythme, vous aurez 70 % du capital en novembre 2031.'];
        yield 'independence soon' => [GoalFixtures::progress(600_000, 660_000, $independence(1_800_000, '2031-10')), 'Mettez de côté 194 € par mois pour tenir la date. À votre rythme actuel, 100 € par mois, ce serait en mai 2036.'];
    }

    #[DataProvider('situations')]
    public function testTheSentencesSayWhatToDo(GoalProgress $progress, string $expected): void
    {
        $advice = (new GoalAdvice(new IdentityTranslator()))->of($progress);

        self::assertSame($expected, str_replace(["\u{202F}", "\u{A0}"], ' ', trim($advice['lead'] . ' ' . $advice['detail'])));
    }
}
