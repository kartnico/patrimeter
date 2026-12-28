<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\ReminderRhythm;
use Patrimeter\Domain\UserId;

/**
 * Reminders to enter the balances (`entry_reminders` table): rhythm and hour (ReminderRhythm), language, moment until which
 * they are dealt with (the choice, then each email), fingerprint of the unsubscribe link, span of the active accounts.
 * Whether the month is already entered is read from the months of the statements, which are in clear (never an amount);
 * whether an account is active in it, from that span (months only), recorded in session since the accounts themselves are
 * encrypted.
 */
final class EntryReminderRepository
{
    /** Moments in the time of the application, compared as texts. */
    public const string MOMENT = 'Y-m-d H:i';

    public function __construct(private readonly Connection $connection) {}

    public function find(UserId $user): ?ReminderRhythm
    {
        $row = $this->connection->fetchAssociative('SELECT rhythm, hour FROM entry_reminders WHERE user_id = ?', [$user->value]);

        return $row === false ? null : ReminderRhythm::tryFrom(Row::string($row, 'rhythm'), Row::int($row, 'hour'));
    }

    /** The reminders start after this moment: a choice made on a Wednesday sends nothing for the Monday before. */
    public function save(UserId $user, ReminderRhythm $rhythm, string $locale, \DateTimeImmutable $from): void
    {
        $this->connection->executeStatement(
            'INSERT INTO entry_reminders (user_id, rhythm, hour, locale, handled_until) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(user_id) DO UPDATE SET rhythm = excluded.rhythm, hour = excluded.hour, locale = excluded.locale, handled_until = excluded.handled_until',
            [$user->value, $rhythm->code(), $rhythm->hour, $locale, $from->format(self::MOMENT)],
        );
    }

    /** Span of the user's active accounts (AccountActivity): first month, last closing month excluded (null: open). */
    public function saveActivity(UserId $user, ?Month $from, ?Month $until): void
    {
        $this->connection->executeStatement(
            'UPDATE entry_reminders SET activity_known = 1, active_from = ?, active_until = ? WHERE user_id = ?',
            [$from?->toString(), $until?->toString(), $user->value],
        );
    }

    public function delete(UserId $user): void
    {
        $this->connection->executeStatement('DELETE FROM entry_reminders WHERE user_id = ?', [$user->value]);
    }

    /** Deletes the reminder whose last email carried this unsubscribe link; false if none. */
    public function deleteByUnsubscribeHash(string $hash): bool
    {
        return $this->connection->executeStatement('DELETE FROM entry_reminders WHERE unsubscribe_hash = ?', [$hash]) > 0;
    }

    public function existsWithUnsubscribeHash(string $hash): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM entry_reminders WHERE unsubscribe_hash = ?', [$hash]) !== false;
    }

    /**
     * Reminders that this month waits for, whatever their rhythm: address confirmed, not a demonstration account, an account
     * active in the month (span unknown: sent, as before it was recorded), and no statement entered for the month.
     *
     * @return list<array{user: UserId, email: string, locale: string, rhythm: ?ReminderRhythm, handled_until: string}>
     */
    public function waitingFor(string $month): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.user_id, u.email, COALESCE(u.email_locale, r.locale) AS locale, r.rhythm, r.hour, r.handled_until
             FROM entry_reminders r JOIN users u ON u.id = r.user_id
             WHERE u.email IS NOT NULL AND u.email_verified_at IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM demo_accounts d WHERE d.user_id = r.user_id)
               AND (r.activity_known = 0 OR (r.active_from <= ? AND (r.active_until IS NULL OR r.active_until > ?)))
               AND NOT EXISTS (SELECT 1 FROM statements s WHERE s.user_id = r.user_id AND s.month = ?)
             ORDER BY r.user_id',
            [$month, $month, $month],
        );

        return array_map(static fn(array $row): array => [
            'user' => UserId::fromString(Row::string($row, 'user_id')),
            'email' => Row::string($row, 'email'),
            'locale' => Row::string($row, 'locale'),
            'rhythm' => ReminderRhythm::tryFrom(Row::string($row, 'rhythm'), Row::int($row, 'hour')),
            'handled_until' => Row::string($row, 'handled_until'),
        ], $rows);
    }

    /** A crashed sender may be replaced after one hour; no database lock is held across SMTP. */
    public function claim(UserId $user, \DateTimeImmutable $time, string $hash, int $now): bool
    {
        return $this->connection->executeStatement(
            'UPDATE entry_reminders SET claim_hash = ?, claim_until = ? WHERE user_id = ?
             AND handled_until < ? AND (claim_until IS NULL OR claim_until <= ?)',
            [$hash, $now + 3600, $user->value, $time->format(self::MOMENT), $now],
        ) === 1;
    }

    public function release(UserId $user, string $hash): void
    {
        $this->connection->executeStatement('UPDATE entry_reminders SET claim_hash = NULL, claim_until = NULL WHERE user_id = ? AND claim_hash = ?', [$user->value, $hash]);
    }

    public function markSent(UserId $user, \DateTimeImmutable $time, string $unsubscribeHash): void
    {
        $this->connection->executeStatement(
            'UPDATE entry_reminders SET handled_until = ?, unsubscribe_hash = ?, claim_hash = NULL, claim_until = NULL WHERE user_id = ? AND claim_hash = ?',
            [$time->format(self::MOMENT), $unsubscribeHash, $user->value, $unsubscribeHash],
        );
    }
}
