<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Game\SaverStyle;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Crypto\DecryptionFailed;
use Patrimeter\Infrastructure\Persistence\GameRepository;
use Patrimeter\Security\Vault\Vault;
use Patrimeter\Security\Vault\VaultLockedException;
use Patrimeter\Tests\Support\IntegrationTestCase;
use Patrimeter\Tests\Support\TestUsers;

/** Challenges encrypted with the key of their owner, the entry streak readable without it (monthly reminder). */
final class GameRepositoryTest extends IntegrationTestCase
{
    public function testOnlyTheOwnersKeyOpensTheChallenges(): void
    {
        $owner = self::owner();
        $game = $this->fill($owner);

        $row = self::service(Connection::class)->fetchAssociative('SELECT * FROM game_settings');
        self::assertIsArray($row);
        self::assertSame(['user_id', 'enabled', 'first_steps_hidden', 'streak_stars', 'ciphertext'], array_keys($row), 'nothing else is stored');
        // The words with the quotes of their JSON: alone, a short one ("ant") sometimes occurs by chance in base64.
        self::assertStringStartsWith('v1.', self::stored($owner));
        foreach (['"ant"', '"protected"', '"serene"', '"precaution"', '"streak"', '2026-11'] as $clear) {
            self::assertStringNotContainsString($clear, self::stored($owner));
        }

        self::service(Vault::class)->reset();
        self::assertTrue($game->isEnabled($owner));
        self::assertSame(2, $game->streakStars($owner), 'for the monthly reminder, sent without the key');
        $this->expectException(VaultLockedException::class);
        $game->stars($owner);
    }

    /** Another user's row, or another key: nothing opens. */
    public function testChallengesMovedToAnotherUserDoNotOpen(): void
    {
        $owner = self::owner();
        $game = $this->fill($owner);
        $other = TestUsers::create(self::getContainer(), TestUsers::OTHER_EMAIL);
        self::service(Connection::class)->executeStatement(
            'INSERT INTO game_settings (user_id, ciphertext) SELECT ?, ciphertext FROM game_settings WHERE user_id = ?',
            [$other->value, $owner->value],
        );

        $this->expectException(DecryptionFailed::class);
        $game->stars($other);
    }

    public function testWhatTheMigrationLeftInClearIsEncryptedAtTheFirstReading(): void
    {
        $owner = self::owner();
        $connection = self::service(Connection::class);
        $connection->insert('game_settings', ['user_id' => $owner->value, 'first_steps_hidden' => 1, 'streak_stars' => 2, 'ciphertext' => json_encode([
            'style' => 'ant', 'savings_rate_target' => 20, 'floor' => 'protected', 'best_floor' => 'serene',
            'stars' => ['streak' => ['stars' => 2, 'earned_on' => '2026-10-01', 'pending' => 0], 'precaution' => ['stars' => 3, 'earned_on' => '2026-11-02', 'pending' => 1]],
        ], JSON_THROW_ON_ERROR)]);
        $game = self::service(GameRepository::class);

        self::assertTrue($game->isEnabled($owner));
        self::assertStringContainsString('serene', self::stored($owner), 'without the key, nothing changes');
        $expected = ['enabled' => true, 'style' => SaverStyle::Ant, 'first_steps_hidden' => true, 'savings_rate_target' => 20, 'floor' => SaverStage::Protected, 'best_floor' => SaverStage::Serene];
        self::assertSame($expected, $game->settings($owner));

        self::assertStringStartsWith('v1.', self::stored($owner));
        self::assertSame($expected, $game->settings($owner), 'read again, encrypted');
        self::assertSame(['streak' => 2, 'precaution' => 3], $game->stars($owner));
        self::assertSame(2, $game->streakStars($owner));
        self::assertSame(['precaution' => 3], $game->claimAnnouncements($owner), 'the stars not announced yet still are');
        self::assertSame([], $game->claimAnnouncements($owner));
    }

    public function testStarsAreNeverLoweredAndAnUnchangedRowIsNotWrittenAgain(): void
    {
        $owner = self::owner();
        $game = $this->fill($owner);
        $stored = self::stored($owner);

        $game->raise($owner, Challenge::Precaution, 1, '2026-12-01');
        $game->saveStyle($owner, SaverStyle::Ant);
        $game->saveFloors($owner, SaverStage::Protected, SaverStage::Serene);
        self::assertSame($stored, self::stored($owner));
        self::assertSame(['streak' => 2, 'precaution' => 3], $game->stars($owner));

        $game->raise($owner, Challenge::Streak, 3, '2026-12-01');
        self::assertSame(3, $game->streakStars($owner));
    }

    /** Two pages open at the same time: the change of the other one, written in between, is kept. */
    public function testAChangeMadeMeanwhileByAnotherPageIsKept(): void
    {
        $owner = self::owner();
        $game = self::service(GameRepository::class);
        $game->saveStyle($owner, SaverStyle::Ant);
        $other = self::stored($owner);
        $game->saveStyle($owner, null);
        $connection = self::service(Connection::class);
        $connection->executeStatement('CREATE TEMP TABLE other_page (ciphertext TEXT)');
        $connection->insert('other_page', ['ciphertext' => $other]);
        $connection->executeStatement(
            'CREATE TEMP TRIGGER meanwhile BEFORE INSERT ON main.game_settings WHEN EXISTS (SELECT 1 FROM temp.other_page) BEGIN
                UPDATE game_settings SET ciphertext = (SELECT ciphertext FROM temp.other_page);
                DELETE FROM other_page;
             END',
        );

        $game->raise($owner, Challenge::Budget, 2, '2026-11-15');

        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM temp.other_page'), 'the other page wrote in between');
        self::assertSame(SaverStyle::Ant, $game->settings($owner)['style']);
        self::assertSame(['budget' => 2], $game->stars($owner));
    }

    private function fill(UserId $owner): GameRepository
    {
        $game = self::service(GameRepository::class);
        $game->saveStyle($owner, SaverStyle::Ant);
        $game->saveSavingsRateTarget($owner, 20);
        $game->saveFloors($owner, SaverStage::Protected, SaverStage::Serene);
        $game->raise($owner, Challenge::Streak, 2, '2026-11-15');
        $game->raise($owner, Challenge::Precaution, 3, '2026-11-15');

        return $game;
    }

    private static function stored(UserId $owner): string
    {
        $stored = self::service(Connection::class)->fetchOne('SELECT ciphertext FROM game_settings WHERE user_id = ?', [$owner->value]);
        self::assertIsString($stored);

        return $stored;
    }
}
