<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use SensitiveParameter;

/**
 * Empties ReadMemory at each write, whatever the table and the repository, and when a transaction starts or is cancelled:
 * what is read next always comes from the database, and no repository has to think of it.
 */
#[AsMiddleware]
final class ForgetOnWrite implements Middleware
{
    public function __construct(private readonly ReadMemory $memory) {}

    #[\Override]
    public function wrap(Driver $driver): Driver
    {
        return new class ($driver, $this->memory) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly ReadMemory $memory)
            {
                parent::__construct($driver);
            }

            #[\Override]
            public function connect(#[SensitiveParameter] array $params): Connection
            {
                return new class (parent::connect($params), $this->memory) extends AbstractConnectionMiddleware {
                    public function __construct(Connection $connection, private readonly ReadMemory $memory)
                    {
                        parent::__construct($connection);
                    }

                    #[\Override]
                    public function prepare(string $sql): Statement
                    {
                        $statement = parent::prepare($sql);

                        return preg_match('/\A\s*SELECT\b/i', $sql) === 1 ? $statement : new class ($statement, $this->memory) extends AbstractStatementMiddleware {
                            public function __construct(Statement $statement, private readonly ReadMemory $memory)
                            {
                                parent::__construct($statement);
                            }

                            #[\Override]
                            public function execute(): Result
                            {
                                try {
                                    return parent::execute();
                                } finally {
                                    $this->memory->reset();
                                }
                            }
                        };
                    }

                    /** Every other change goes through here: writes without parameters, savepoints. */
                    #[\Override]
                    public function exec(string $sql): int|string
                    {
                        try {
                            return parent::exec($sql);
                        } finally {
                            $this->memory->reset();
                        }
                    }

                    #[\Override]
                    public function beginTransaction(): void
                    {
                        parent::beginTransaction();
                        $this->memory->reset();
                    }

                    #[\Override]
                    public function rollBack(): void
                    {
                        parent::rollBack();
                        $this->memory->reset();
                    }
                };
            }
        };
    }
}
