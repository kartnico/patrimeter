<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;

/** Maintenance of the SQLite database, run by the scheduled tasks. */
final class DatabaseMaintenance
{
    public function __construct(private readonly Connection $connection) {}

    /** True if the database answers a query (monitoring). */
    public function isReachable(): bool
    {
        try {
            return $this->connection->fetchOne('SELECT 1') !== false;
        } catch (\Doctrine\DBAL\Exception) {
            return false;
        }
    }

    /** Size of the database in bytes (pages × page size), for the administration's status page; null if unknown. */
    public function size(): ?int
    {
        try {
            $row = $this->connection->fetchAssociative('SELECT page_count * page_size AS size FROM pragma_page_count(), pragma_page_size()');
        } catch (\Doctrine\DBAL\Exception) {
            return null;
        }

        return $row === false ? null : Row::int($row, 'size');
    }

    /** Updates the statistics SQLite uses to choose its indexes (recommended periodically). */
    public function optimize(): void
    {
        $this->connection->executeStatement('PRAGMA optimize');
    }
}
