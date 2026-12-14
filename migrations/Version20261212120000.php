<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pyramid of habits (4.0.0): the floor standing at the last measure, read by the dashboard without measuring again, and
 * the highest floor ever reached, which tells a floor to rebuild from a floor never built. Floor names only, without any
 * amount: in clear, like the stars.
 */
final class Version20261212120000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Pyramide d\'habitudes : étage atteint et plus haut étage jamais atteint';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE game_settings ADD COLUMN floor TEXT CHECK (floor IS NULL OR floor IN ('discovery', 'organized', 'protected', 'serene', 'builder'))");
        $this->addSql("ALTER TABLE game_settings ADD COLUMN best_floor TEXT CHECK (best_floor IS NULL OR best_floor IN ('discovery', 'organized', 'protected', 'serene', 'builder'))");
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_settings DROP COLUMN best_floor');
        $this->addSql('ALTER TABLE game_settings DROP COLUMN floor');
    }
}
