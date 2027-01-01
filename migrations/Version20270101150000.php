<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Subscriptions sold by the rules (4.9.0): when the contract was made, the e-mails that the law asks for (confirmation of
 * the contract, notice before a yearly renewal), and what the user has asked, to stop or to go back on the contract, with
 * its date and whether Stripe knows it. Contracts made before this version are not confirmed again.
 */
final class Version20270101150000 extends AbstractMigration
{
    private const array COLUMNS = ['started_at', 'confirmed_at', 'renewal_told', 'ending', 'ending_at', 'ending_done'];

    #[\Override]
    public function getDescription(): string
    {
        return 'Abonnements : date du contrat, e-mails obligatoires, résiliation et rétractation';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subscriptions ADD COLUMN started_at TEXT');
        $this->addSql('ALTER TABLE subscriptions ADD COLUMN confirmed_at TEXT');
        $this->addSql('ALTER TABLE subscriptions ADD COLUMN renewal_told TEXT');
        $this->addSql("ALTER TABLE subscriptions ADD COLUMN ending TEXT CHECK (ending IN ('cancellation', 'withdrawal'))");
        $this->addSql('ALTER TABLE subscriptions ADD COLUMN ending_at TEXT');
        $this->addSql('ALTER TABLE subscriptions ADD COLUMN ending_done INTEGER NOT NULL DEFAULT 1 CHECK (ending_done IN (0, 1))');
        $this->addSql('UPDATE subscriptions SET confirmed_at = checked_at WHERE subscription IS NOT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        foreach (array_reverse(self::COLUMNS) as $column) {
            $this->addSql("ALTER TABLE subscriptions DROP COLUMN $column");
        }
    }
}
