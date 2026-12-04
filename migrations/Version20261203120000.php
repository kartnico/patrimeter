<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Administration of the instance: the single admin account (separate from the users, without any portfolio), the setup
 * code that lets the wizard create it, and the journal of the admin's actions.
 *
 * - admin_account: one row at most (id = 1). TOTP secret encrypted by AuthSecrets; totp_confirmed_at null while the
 *   wizard waits for the first code; last_totp_step refuses a code used twice.
 * - admin_setup_code: one row at most, the SHA-256 hash of the code printed by app:admin:setup-code, and its expiry.
 * - admin_journal: action, target encrypted by AuthSecrets (an identifier of a user), date (UTC timestamp).
 */
final class Version20261203120000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Compte d\'administration, code d\'installation et journal d\'administration';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE admin_account (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            uuid TEXT NOT NULL,
            login TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            totp_secret TEXT NOT NULL,
            totp_confirmed_at INTEGER DEFAULT NULL,
            last_totp_step INTEGER NOT NULL DEFAULT 0,
            session_stamp TEXT NOT NULL,
            created_at INTEGER NOT NULL,
            last_login_at INTEGER DEFAULT NULL
        )');
        $this->addSql('CREATE TABLE admin_setup_code (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            code_hash TEXT NOT NULL,
            expires_at INTEGER NOT NULL
        )');
        $this->addSql('CREATE TABLE admin_journal (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            action TEXT NOT NULL,
            target TEXT DEFAULT NULL,
            created_at INTEGER NOT NULL
        )');
        $this->addSql('CREATE INDEX admin_journal_created ON admin_journal (created_at)');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE admin_journal');
        $this->addSql('DROP TABLE admin_setup_code');
        $this->addSql('DROP TABLE admin_account');
    }
}
