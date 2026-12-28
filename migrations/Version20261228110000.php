<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Reminder to enter the balances at the rhythm of the user (4.8.0): a date of the month, a weekday of the month (the first
 * Monday) or a weekday of every week, at an hour, instead of a day from 1 to 28 at nine. handled_until (local time) says
 * until when the reminders are dealt with, sent or from before the choice; it replaces the last month sent, since a month
 * can now have several. The day chosen, the languages and the unsubscribe links are kept.
 */
final class Version20261228110000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Rappel de saisie : rythme (date, jour du mois, chaque semaine) et heure';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE entry_reminders RENAME TO entry_reminders_monthly');
        $this->addSql(<<<'SQL'
            CREATE TABLE entry_reminders (
                user_id          TEXT NOT NULL PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
                rhythm           TEXT NOT NULL CHECK (rhythm GLOB 'date:*' OR rhythm GLOB 'weekday:*:[1-7]' OR rhythm GLOB 'week:[1-7]'),
                hour             INTEGER NOT NULL CHECK (hour BETWEEN 0 AND 23),
                locale           TEXT NOT NULL CHECK (locale IN ('fr', 'en')),
                handled_until    TEXT NOT NULL,
                unsubscribe_hash TEXT,
                claim_hash       TEXT,
                claim_until      INTEGER,
                activity_known   INTEGER NOT NULL DEFAULT 0,
                active_from      TEXT,
                active_until     TEXT
            ) WITHOUT ROWID
            SQL);
        // Sent this month: nothing more before the next one. Never sent: the reminder of this month still leaves.
        $this->addSql(<<<'SQL'
            INSERT INTO entry_reminders (user_id, rhythm, hour, locale, handled_until, unsubscribe_hash, activity_known, active_from, active_until)
            SELECT user_id, 'date:' || day, 9, locale, COALESCE(last_sent_month || '-28 23:59', ''), unsubscribe_hash, activity_known, active_from, active_until
            FROM entry_reminders_monthly
            SQL);
        $this->addSql('DROP TABLE entry_reminders_monthly');
        $this->addSql('CREATE UNIQUE INDEX entry_reminders_unsubscribe ON entry_reminders(unsubscribe_hash)');
    }

    /** A rhythm that the former table cannot say becomes the 25th, its default day. */
    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE entry_reminders RENAME TO entry_reminders_rhythm');
        $this->addSql(<<<'SQL'
            CREATE TABLE entry_reminders (
                user_id          TEXT NOT NULL PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
                day              INTEGER NOT NULL CHECK (day BETWEEN 1 AND 28),
                locale           TEXT NOT NULL CHECK (locale IN ('fr', 'en')),
                last_sent_month  TEXT,
                unsubscribe_hash TEXT,
                claim_hash       TEXT,
                claim_until      INTEGER,
                activity_known   INTEGER NOT NULL DEFAULT 0,
                active_from      TEXT,
                active_until     TEXT
            ) WITHOUT ROWID
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO entry_reminders (user_id, day, locale, last_sent_month, unsubscribe_hash, activity_known, active_from, active_until)
            SELECT user_id, CASE WHEN rhythm GLOB 'date:[0-9]*' THEN CAST(substr(rhythm, 6) AS INTEGER) ELSE 25 END, locale,
                   NULLIF(substr(handled_until, 1, 7), ''), unsubscribe_hash, activity_known, active_from, active_until
            FROM entry_reminders_rhythm
            SQL);
        $this->addSql('DROP TABLE entry_reminders_rhythm');
        $this->addSql('CREATE UNIQUE INDEX entry_reminders_unsubscribe ON entry_reminders(unsubscribe_hash)');
    }
}
