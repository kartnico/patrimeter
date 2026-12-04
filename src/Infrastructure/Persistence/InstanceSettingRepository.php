<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;

/**
 * Settings of the instance changed in the administration (table instance_settings), values already encrypted
 * (InstanceSettings). Instance-wide, hence no user_id: no user reads or writes them.
 */
final class InstanceSettingRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @return array<string, string> encrypted values by name */
    public function all(): array
    {
        $values = [];
        foreach ($this->connection->fetchAllAssociative('SELECT name, value FROM instance_settings') as $row) {
            $values[Row::string($row, 'name')] = Row::string($row, 'value');
        }

        return $values;
    }

    public function save(string $name, string $encryptedValue, int $now): void
    {
        $this->connection->executeStatement('INSERT OR REPLACE INTO instance_settings (name, value, updated_at) VALUES (?, ?, ?)', [$name, $encryptedValue, $now]);
    }

    /**
     * Key rotation: replaces the ciphertext only if it is still the one read, never recreating a deleted setting; false
     * if it changed or disappeared in the meantime (the newer value stays).
     */
    public function replace(string $name, string $previous, string $encryptedValue): bool
    {
        return $this->connection->executeStatement('UPDATE instance_settings SET value = ? WHERE name = ? AND value = ?', [$encryptedValue, $name, $previous]) === 1;
    }

    public function delete(string $name): void
    {
        $this->connection->executeStatement('DELETE FROM instance_settings WHERE name = ?', [$name]);
    }
}
