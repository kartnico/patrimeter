<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\ReadMemory;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\QueryCounter;
use Patrimeter\Tests\Support\TestUsers;

/**
 * Memory of what was read and decrypted (ReadMemory): the same thing is read once, and what is read after a write, from
 * whatever repository, is always what the database holds (ForgetOnWrite).
 */
final class ReadMemoryTest extends FunctionalTestCase
{
    private StatementRepository $statements;
    private UserId $user;
    private int $account;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->statements = self::service(StatementRepository::class);
        $this->user = self::owner();
        $this->account = self::createAccount('Livret A', 'livret_a');
        $this->statements->save($this->user, $this->account, Month::fromString('2026-10'), 100);
    }

    public function testTheSameThingIsReadOnce(): void
    {
        self::assertGreaterThan(0, $this->queries());
        self::assertSame(0, $this->queries());
    }

    public function testAWriteIsSeenAtOnce(): void
    {
        self::assertSame([$this->account => ['2026-10' => 100]], $this->statements->all($this->user));
        $this->statements->save($this->user, $this->account, Month::fromString('2026-10'), 200);
        self::assertSame([$this->account => ['2026-10' => 200]], $this->statements->all($this->user));

        // From another repository: deleting the account deletes its statements.
        self::service(AccountRepository::class)->delete($this->user, $this->account);
        self::assertSame([], $this->statements->all($this->user));
    }

    /** Written without any repository: a statement executed several times, or without parameters. */
    public function testAWriteMadeElsewhereIsSeenToo(): void
    {
        $connection = self::service(Connection::class);
        $delete = $connection->prepare('DELETE FROM statements WHERE month = ?');
        foreach (['2026-10', '2026-11'] as $month) {
            $this->statements->save($this->user, $this->account, Month::fromString($month), 100);
            self::assertCount(1, $this->statements->all($this->user));
            $delete->bindValue(1, $month);
            $delete->executeStatement();
            self::assertSame([], $this->statements->all($this->user));
        }
        $this->statements->save($this->user, $this->account, Month::fromString('2026-10'), 100);
        self::assertCount(1, $this->statements->all($this->user));
        $connection->executeStatement('DELETE FROM statements');
        self::assertSame([], $this->statements->all($this->user));
    }

    /** Inside a transaction, everything is read again; cancelled, what it had read is forgotten. */
    public function testATransactionStartsAndIsCancelledWithoutMemory(): void
    {
        $connection = self::service(Connection::class);
        $this->queries();
        $connection->beginTransaction();
        $queries = $this->queries();
        $this->statements->save($this->user, $this->account, Month::fromString('2026-10'), 300);
        $inside = $this->statements->all($this->user);
        $connection->rollBack();
        self::assertGreaterThan(0, $queries);
        self::assertSame(300, $inside[$this->account]['2026-10']);
        self::assertSame(100, $this->statements->all($this->user)[$this->account]['2026-10']);
    }

    public function testEachOwnerAndEachMonthHasItsOwn(): void
    {
        $other = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        TestUsers::unlock(static::getContainer(), $other);
        self::assertCount(1, $this->statements->all($this->user));
        self::assertSame([], $this->statements->all($other));

        self::createBudget($this->user, 'Camille', 'Logement', 'Loyer', 100_000, '2026-10');
        self::createBudget($other, 'Alex', 'Logement', 'Loyer', 50_000, '2026-11');
        $budgets = self::service(BudgetRepository::class);
        self::assertNull($budgets->budgetAt($this->user, Month::fromString('2026-09')));
        self::assertNotNull($budgets->budgetAt($this->user, Month::fromString('2026-10')));
        self::assertSame(['Camille'], array_values($budgets->household($this->user)->adults ?? []));
        self::assertSame(['Alex'], array_values($budgets->household($other)->adults ?? []));
    }

    public function testNothingIsKeptBetweenTwoRequests(): void
    {
        $this->queries();
        self::service(ReadMemory::class)->reset();
        self::assertGreaterThan(0, $this->queries());
    }

    /** Number of queries needed to read the statements now. */
    private function queries(): int
    {
        $before = QueryCounter::$count;
        $this->statements->all($this->user);

        return QueryCounter::$count - $before;
    }
}
