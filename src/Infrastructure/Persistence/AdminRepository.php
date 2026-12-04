<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;

/**
 * The instance's administration (tables admin_account, admin_setup_code and admin_journal): the single admin account,
 * the setup code of the wizard and the journal of the admin's actions. No portfolio here, hence no user_id: the admin is
 * not a user. Secrets arrive already encrypted or hashed (AdminAccounts, AdminJournal).
 *
 * @phpstan-type AdminRow array{uuid: string, login: string, password_hash: string, totp_secret: string, totp_confirmed_at: ?int, last_totp_step: int, session_stamp: string, created_at: int, last_login_at: ?int}
 * @phpstan-type JournalRow array{id: int, action: string, target: ?string, ip: ?string, created_at: int}
 */
final class AdminRepository
{
    public function __construct(private readonly Connection $connection) {}

    /** @return AdminRow|null the admin account, confirmed or still waiting for its first TOTP code */
    public function account(): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT uuid, login, password_hash, totp_secret, totp_confirmed_at, last_totp_step, session_stamp, created_at, last_login_at FROM admin_account WHERE id = 1');
        if ($row === false) {
            return null;
        }

        return [
            'uuid' => Row::string($row, 'uuid'),
            'login' => Row::string($row, 'login'),
            'password_hash' => Row::string($row, 'password_hash'),
            'totp_secret' => Row::string($row, 'totp_secret'),
            'totp_confirmed_at' => Row::nullableInt($row, 'totp_confirmed_at'),
            'last_totp_step' => Row::int($row, 'last_totp_step'),
            'session_stamp' => Row::string($row, 'session_stamp'),
            'created_at' => Row::int($row, 'created_at'),
            'last_login_at' => Row::nullableInt($row, 'last_login_at'),
        ];
    }

    /**
     * Account waiting for its first TOTP code, in place of any other unconfirmed one; false if a confirmed admin
     * already exists (nothing changed).
     */
    public function savePending(string $uuid, string $login, string $passwordHash, string $totpSecret, string $sessionStamp, string $setupCodeHash, int $now): bool
    {
        return $this->connection->transactional(function (Connection $connection) use ($uuid, $login, $passwordHash, $totpSecret, $sessionStamp, $setupCodeHash, $now): bool {
            $connection->executeStatement('DELETE FROM admin_account WHERE id = 1 AND totp_confirmed_at IS NULL');

            return $connection->executeStatement(
                'INSERT OR IGNORE INTO admin_account (id, uuid, login, password_hash, totp_secret, session_stamp, setup_code_hash, created_at) VALUES (1, ?, ?, ?, ?, ?, ?, ?)',
                [$uuid, $login, $passwordHash, $totpSecret, $sessionStamp, $setupCodeHash, $now],
            ) === 1;
        });
    }

    /** The setup code that allowed this pending account is still the one in force and has not expired. */
    public function isPendingCodeCurrent(string $uuid, int $now): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM admin_account a JOIN admin_setup_code c ON c.id = 1 AND c.code_hash = a.setup_code_hash AND c.expires_at > ?
              WHERE a.id = 1 AND a.uuid = ? AND a.totp_confirmed_at IS NULL',
            [$now, $uuid],
        ) !== false;
    }

    /**
     * First valid TOTP code of the wizard: the account becomes usable and the setup code is spent, provided the code that
     * allowed the account is still the one in force and has not expired (a newer code, or 24 hours, ends the attempt).
     */
    public function confirm(string $uuid, int $step, int $now): bool
    {
        return $this->connection->transactional(function (Connection $connection) use ($uuid, $step, $now): bool {
            $confirmed = $connection->executeStatement(
                'UPDATE admin_account SET totp_confirmed_at = ?, last_totp_step = ?, setup_code_hash = NULL
                  WHERE id = 1 AND uuid = ? AND totp_confirmed_at IS NULL
                    AND setup_code_hash = (SELECT code_hash FROM admin_setup_code WHERE id = 1 AND expires_at > ?)',
                [$now, $step, $uuid, $now],
            ) === 1;
            if ($confirmed) {
                $connection->executeStatement('DELETE FROM admin_setup_code');
            }

            return $confirmed;
        });
    }

    /** Spends a TOTP time step: false if this step or a later one was already used (code replayed). Atomic. */
    public function useTotpStep(string $uuid, int $step, int $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE admin_account SET last_totp_step = ?, last_login_at = ? WHERE id = 1 AND uuid = ? AND last_totp_step < ?',
            [$step, $now, $uuid, $step],
        ) === 1;
    }

    /** Key rotation: only if the ciphertext is still the one read (the account was not reset in the meantime). */
    public function replaceTotpSecret(string $uuid, string $previous, string $totpSecret): void
    {
        $this->connection->executeStatement('UPDATE admin_account SET totp_secret = ? WHERE id = 1 AND uuid = ? AND totp_secret = ?', [$totpSecret, $uuid, $previous]);
    }

    /** Removes the admin account (app:admin:reset): the wizard comes back with a new setup code. */
    public function delete(): void
    {
        $this->connection->executeStatement('DELETE FROM admin_account');
    }

    /** Replaces the setup code (its hash only) and its expiry. */
    public function storeSetupCode(string $codeHash, int $expiresAt): void
    {
        $this->connection->executeStatement('INSERT OR REPLACE INTO admin_setup_code (id, code_hash, expires_at) VALUES (1, ?, ?)', [$codeHash, $expiresAt]);
    }

    /** @return array{code_hash: string, expires_at: int}|null */
    public function setupCode(): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT code_hash, expires_at FROM admin_setup_code WHERE id = 1');

        return $row === false ? null : ['code_hash' => Row::string($row, 'code_hash'), 'expires_at' => Row::int($row, 'expires_at')];
    }

    /** New line of the journal; its target is encrypted afterwards, bound to the line's identifier. */
    public function addJournalLine(string $action, ?string $ip, int $now): int
    {
        $this->connection->executeStatement('INSERT INTO admin_journal (action, ip, created_at) VALUES (?, ?, ?)', [$action, $ip, $now]);

        return (int) $this->connection->lastInsertId();
    }

    public function setJournalTarget(int $id, string $target): void
    {
        $this->connection->executeStatement('UPDATE admin_journal SET target = ? WHERE id = ? AND target IS NULL', [$target, $id]);
    }

    /** Key rotation: only if the ciphertext is still the one read. */
    public function replaceJournalTarget(int $id, string $previous, string $target): void
    {
        $this->connection->executeStatement('UPDATE admin_journal SET target = ? WHERE id = ? AND target = ?', [$target, $id, $previous]);
    }

    /** @return list<JournalRow> latest lines first */
    public function journal(int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, action, target, ip, created_at FROM admin_journal ORDER BY id DESC LIMIT ?', [$limit]);

        return array_map(static fn(array $row): array => [
            'id' => Row::int($row, 'id'),
            'action' => Row::string($row, 'action'),
            'target' => Row::nullableString($row, 'target'),
            'ip' => Row::nullableString($row, 'ip'),
            'created_at' => Row::int($row, 'created_at'),
        ], $rows);
    }

    /** @return array<int, string> encrypted targets by line, for the key rotation */
    public function journalTargets(): array
    {
        $targets = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, target FROM admin_journal WHERE target IS NOT NULL') as $row) {
            $targets[Row::int($row, 'id')] = Row::string($row, 'target');
        }

        return $targets;
    }
}
