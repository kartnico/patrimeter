<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Domain\Goal\GoalOverview;
use Patrimeter\Domain\Goal\GoalPart;
use Patrimeter\Domain\Goal\GoalProgress;
use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Level;
use Patrimeter\Tests\Support\GoalFixtures;
use Patrimeter\Twig\GoalFigures;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/** Figures behind a savings goal, line by line. */
final class GoalFiguresTest extends TestCase
{
    public function testTheEffortIsSetAgainstThePaceAndTheBudget(): void
    {
        self::assertSame([
            'Point de départ : 6 000,00 € (mai 2026)',
            'Montant actuel : 6 600,00 € (Mesuré sur 2 comptes choisis, Livret A : 5 000 €, LDDS : 1 600 €, 55 % de la cible ; la trajectoire prévue en donne 66 % ce mois-ci)',
            'Cible : 12 000,00 € (novembre 2027)',
            'Effort nécessaire : 450,00 € / mois',
            'Prévu au budget : 300,00 € / mois',
            'Rythme constaté : 100,00 € / mois (moyenne des 6 derniers mois)',
            'Atteint à ce rythme : mai 2031 (3 ans après la date prévue)',
        ], self::figures(GoalFixtures::progress(600_000, 660_000, planned: 30_000), GoalFixtures::parts(['Livret A' => 500_000, 'LDDS' => 160_000])));
    }

    public function testTheDelayIsGivenInMonthsUpToTwoYears(): void
    {
        self::assertContains('Atteint à ce rythme : octobre 2029 (23 mois après la date prévue)', self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 1_010_000))));
        self::assertContains('Atteint à ce rythme : novembre 2029 (2 ans après la date prévue)', self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 1_020_000))));
        self::assertContains('Atteint à ce rythme : novembre 2027', self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 780_000))), 'on the date');
        self::assertContains('Atteint à ce rythme : pas dans les 100 ans', self::figures(GoalFixtures::progress(660_000, 660_000)));
    }

    public function testARecentGoalHasNoPaceYet(): void
    {
        $figures = self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(start: '2026-11')));

        self::assertSame(['Rythme constaté : à mesurer (à partir du mois prochain)'], array_slice($figures, -1));
        self::assertContains('Rythme constaté : 100,00 € / mois (moyenne du dernier mois)', self::figures(GoalFixtures::progress(600_000, 610_000, GoalFixtures::goal(start: '2026-10'))));
    }

    public function testThereIsNoEffortLeftOnceReachedOrOverdue(): void
    {
        self::assertSame(['Point de départ : 6 000,00 € (mai 2026)', 'Montant actuel : 12 000,00 € (Mesuré sur 2 comptes choisis)', 'Cible : 12 000,00 € (novembre 2027)'], self::figures(GoalFixtures::progress(600_000, 1_200_000)));
        self::assertCount(3, self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(targetMonth: '2026-10'), 30_000)));
    }

    public function testTheTargetTellsWhereItComesFrom(): void
    {
        self::assertContains('Cible : 12 000,00 € (novembre 2027, 6 mois de dépenses du budget)', self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(spendingMonths: 6))));
        self::assertContains('Cible : 300 000,00 € (novembre 2027, 12 000 € de dépenses par an au budget ÷ 4 %)', self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 30_000_000, withdrawalRate: 400))));
        self::assertContains('Cible : 300 000,00 € (novembre 2027, 10 500 € de dépenses par an au budget ÷ 3,5 %)', self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(target: 30_000_000, withdrawalRate: 350))));
    }

    public function testAnAssumedReturnIsSetApart(): void
    {
        $figures = self::figures(GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(withdrawalRate: 400, assumedReturn: 1_200)));
        self::assertContains('Effort nécessaire : 450,00 € / mois (364,37 € / mois avec 12 % de rendement réel supposé)', $figures);
        self::assertContains('Atteint à ce rythme : mai 2031 (3 ans après la date prévue, mai 2029 avec le rendement supposé)', $figures);

        $figures = self::figures(GoalFixtures::progress(660_000, 660_000, GoalFixtures::goal(withdrawalRate: 400, assumedReturn: -250)));
        self::assertContains('Atteint à ce rythme : pas dans les 100 ans (pas dans les 100 ans non plus avec le rendement supposé)', $figures);
    }

    public function testThePerimeterIsNamed(): void
    {
        $measured = static fn(GoalScope $scope, ?Level $level = null): string => self::figures(
            GoalFixtures::progress(600_000, 660_000, GoalFixtures::goal(scope: $scope, level: $level)),
            [new GoalPart(Level::Precaution, 660_000)],
        )[1];

        self::assertStringContainsString('(Mesuré sur le niveau Épargne de précaution, Épargne de précaution : 6 600 €, ', $measured(GoalScope::Level, Level::Precaution));
        self::assertStringContainsString('(Mesuré sur le patrimoine net, ', $measured(GoalScope::NetWorth));
        self::assertStringContainsString('(Mesuré sur le patrimoine net hors résidence principale, ', $measured(GoalScope::NetWorthWithoutResidence));
    }

    /**
     * @param list<GoalPart> $parts
     *
     * @return list<string> "label : value (notes)"
     */
    private static function figures(GoalProgress $progress, array $parts = []): array
    {
        return array_map(
            static fn(array $figure): string => str_replace(["\u{202F}", "\u{A0}"], ' ', $figure['label'] . ' : ' . $figure['value'] . ($figure['notes'] === [] ? '' : ' (' . implode(', ', $figure['notes']) . ')')),
            (new GoalFigures(new IdentityTranslator()))->of(new GoalOverview($progress, $parts, [], [])),
        );
    }
}
