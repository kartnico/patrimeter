<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Goal\GoalScope;
use Patrimeter\Domain\Goal\SavingsGoal;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\SavingsGoalRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\QueryCounter;
use PHPUnit\Framework\Attributes\DataProvider;

/** No N+1 queries: the number of queries of a page does not depend on the number of accounts nor of goals. */
final class QueryCountTest extends FunctionalTestCase
{
    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'comptes' => ['/comptes'];
        yield 'saisie' => ['/saisie'];
        yield 'patrimoine et tout son historique' => ['/?periode=tout&vue=niveaux'];
        yield 'biens' => ['/biens'];
    }

    #[DataProvider('pages')]
    public function testQueryCountDoesNotDependOnTheNumberOfAccounts(string $page): void
    {
        $this->logIn();
        $this->addAccounts(2);
        $few = $this->queriesOf($page);
        self::assertGreaterThan(0, $few, 'le compteur voit bien les requêtes');

        $this->addAccounts(15);
        $many = $this->queriesOf($page);

        self::assertSame($few, $many, "$page : le nombre de requêtes augmente avec le nombre de comptes");
    }

    /** The wealth page needs the accounts, the balances and the budget in several places: read, and decrypted, once. */
    public function testTheWealthPageReadsNothingTwice(): void
    {
        $this->logIn();
        self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-11');
        $this->addAccounts(2);
        self::assertLessThanOrEqual(22, $this->queriesOf('/'));
    }

    public function testQueryCountOfTheGoalsPageDoesNotDependOnTheNumberOfGoals(): void
    {
        $this->logIn();
        self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-11');
        $this->addAccounts(2);
        $this->addGoals(1);
        $few = $this->queriesOf('/objectifs');
        self::assertSelectorCount(1, 'section.goal');

        $this->addGoals(9);
        $many = $this->queriesOf('/objectifs');
        self::assertSelectorCount(10, 'section.goal');

        self::assertSame($few, $many, 'the statements and the budget are read once for all the goals');
    }

    private function addGoals(int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            self::service(SavingsGoalRepository::class)->create(self::owner(), new SavingsGoal(0, "Objectif $i", 1_000_000, Month::fromString('2028-06'), GoalScope::NetWorth, null, [], Month::fromString('2026-01'), 0, $i % 2 === 0 ? 6 : null));
        }
    }

    private function addAccounts(int $count): void
    {
        $statements = self::service(StatementRepository::class);
        for ($i = 0; $i < $count; ++$i) {
            $id = self::createAccount("Compte $i", $i % 2 === 0 ? 'livret_a' : 'lmnp', '2024-01-01');
            $statements->save(self::owner(), $id, Month::fromString('2026-10'), 1_000 + $i);
        }
    }

    private function queriesOf(string $page): int
    {
        // A first visit evens out the measurements (settings at the SQLite connection, session).
        $this->client->request('GET', $page);
        $before = QueryCounter::$count;
        $this->client->request('GET', $page);
        self::assertResponseIsSuccessful();

        return QueryCounter::$count - $before;
    }
}
