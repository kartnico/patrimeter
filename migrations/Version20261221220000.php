<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Challenges encrypted (4.3.0): the declared style, the savings rate aimed at, the floors of the pyramid of habits and the
 * stars of each challenge hold no amount, but tell of the situation of the household (no consumer credit, precaution
 * savings reached…). One ciphertext per user replaces them. Stay in clear: challenges shown or not, first-steps card
 * hidden, and the stars of the entry streak, read by the monthly reminder without the key of the user.
 *
 * Only the user has the key: what was in clear moves to the ciphertext column as JSON, and GameRepository encrypts it the
 * first time it reads it in a session.
 */
final class Version20261221220000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Défis chiffrés : style, taux d\'épargne visé, étages et étoiles dans un seul texte chiffré par utilisateur';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_settings RENAME TO game_settings_clear');
        $this->addSql(<<<'SQL'
            CREATE TABLE game_settings (
                user_id            TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
                enabled            INTEGER NOT NULL DEFAULT 1 CHECK (enabled IN (0, 1)),
                first_steps_hidden INTEGER NOT NULL DEFAULT 0 CHECK (first_steps_hidden IN (0, 1)),
                streak_stars       INTEGER NOT NULL DEFAULT 0 CHECK (streak_stars BETWEEN 0 AND 6),
                ciphertext         TEXT
            )
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO game_settings (user_id, enabled, first_steps_hidden, streak_stars, ciphertext)
            SELECT u.id, COALESCE(s.enabled, 1), COALESCE(s.first_steps_hidden, 0),
                   COALESCE((SELECT stars FROM game_stars WHERE user_id = u.id AND challenge = 'streak'), 0),
                   json_object(
                       'style', s.saver_style, 'savings_rate_target', s.savings_rate_target, 'floor', s.floor, 'best_floor', s.best_floor,
                       'stars', json((
                           SELECT json_group_object(challenge, json_object('stars', stars, 'earned_on', earned_on, 'pending', announcement_pending))
                           FROM game_stars WHERE user_id = u.id
                       ))
                   )
            FROM users u LEFT JOIN game_settings_clear s ON s.user_id = u.id
            WHERE s.user_id IS NOT NULL OR EXISTS (SELECT 1 FROM game_stars WHERE user_id = u.id)
            SQL);
        $this->addSql('DROP TABLE game_stars');
        $this->addSql('DROP TABLE game_settings_clear');
    }

    /** Impossible as soon as something is encrypted: only the users have the keys. */
    #[\Override]
    public function down(Schema $schema): void
    {
        $this->abortIf(
            $this->connection->fetchOne('SELECT 1 FROM game_settings WHERE ciphertext IS NOT NULL LIMIT 1') !== false,
            'Les défis sont chiffrés : sans les clés des utilisateurs, ils ne peuvent pas être remis en clair.',
        );

        $this->addSql('ALTER TABLE game_settings RENAME TO game_settings_encrypted');
        $this->addSql(<<<'SQL'
            CREATE TABLE game_settings (
                user_id            TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
                enabled            INTEGER NOT NULL DEFAULT 1 CHECK (enabled IN (0, 1)),
                saver_style        TEXT CHECK (saver_style IS NULL OR saver_style IN ('ant', 'project', 'home', 'horizon')),
                first_steps_hidden INTEGER NOT NULL DEFAULT 0 CHECK (first_steps_hidden IN (0, 1)),
                savings_rate_target INTEGER CHECK (savings_rate_target IS NULL OR savings_rate_target BETWEEN 1 AND 90),
                floor TEXT CHECK (floor IS NULL OR floor IN ('discovery', 'organized', 'protected', 'serene', 'builder')),
                best_floor TEXT CHECK (best_floor IS NULL OR best_floor IN ('discovery', 'organized', 'protected', 'serene', 'builder'))
            )
            SQL);
        $this->addSql('INSERT INTO game_settings (user_id, enabled, first_steps_hidden) SELECT user_id, enabled, first_steps_hidden FROM game_settings_encrypted');
        $this->addSql('DROP TABLE game_settings_encrypted');
        $this->addSql(<<<'SQL'
            CREATE TABLE game_stars (
                user_id   TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                challenge TEXT NOT NULL CHECK (length(challenge) BETWEEN 1 AND 40),
                stars     INTEGER NOT NULL CHECK (stars BETWEEN 1 AND 6),
                earned_on TEXT NOT NULL CHECK (earned_on GLOB '[0-9][0-9][0-9][0-9]-[0-1][0-9]-[0-3][0-9]'),
                announcement_pending INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (user_id, challenge)
            )
            SQL);
    }
}
