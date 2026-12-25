<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Game\Challenge;
use Patrimeter\Domain\Game\SaverStage;
use Patrimeter\Domain\Game\SaverStyle;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Crypto\Aead;
use Patrimeter\Security\Vault\Vault;

/**
 * Challenges and stars of a user (`game_settings` table). Declared saver style, savings rate aimed at, floors of the
 * pyramid of habits (standing at the last measure, highest ever reached) and best stars of each challenge hold no amount,
 * but tell of the situation of the household: encrypted together with the owner's data key (context tied to the owner).
 * Left in clear: challenges shown or not, first-steps card hidden, and the stars of the entry streak, which the monthly
 * reminder reads without the key.
 *
 * @phpstan-type Star array{stars: int, earned_on: string, pending: int}
 * @phpstan-type Kept array{style: ?string, savings_rate_target: ?int, floor: ?string, best_floor: ?string, stars: array<string, Star>}
 * @phpstan-type Change array{style?: ?string, savings_rate_target?: ?int, floor?: ?string, best_floor?: ?string, stars?: array<string, Star>}
 */
final class GameRepository
{
    private const array NOTHING = ['style' => null, 'savings_rate_target' => null, 'floor' => null, 'best_floor' => null, 'stars' => []];
    /** Changes made at the same time by two pages: attempts before giving up. */
    private const int ATTEMPTS = 5;

    public function __construct(
        private readonly Connection $connection,
        private readonly Vault $vault,
        private readonly ReadMemory $memory,
    ) {}

    /** Challenges shown (the default); in clear. */
    public function isEnabled(UserId $owner): bool
    {
        return $this->row($owner)['enabled'];
    }

    /** Best stars of the entry streak; in clear. */
    public function streakStars(UserId $owner): int
    {
        return $this->row($owner)['streak_stars'];
    }

    /**
     * Defaults when nothing is stored.
     *
     * @return array{enabled: bool, style: ?SaverStyle, first_steps_hidden: bool, savings_rate_target: ?int, floor: ?SaverStage, best_floor: ?SaverStage}
     */
    public function settings(UserId $owner): array
    {
        $row = $this->row($owner);
        $kept = $this->kept($owner, $row['ciphertext']);

        return [
            'enabled' => $row['enabled'],
            'style' => $kept['style'] === null ? null : SaverStyle::tryFrom($kept['style']),
            'first_steps_hidden' => $row['first_steps_hidden'],
            'savings_rate_target' => $kept['savings_rate_target'],
            'floor' => $kept['floor'] === null ? null : SaverStage::tryFrom($kept['floor']),
            'best_floor' => $kept['best_floor'] === null ? null : SaverStage::tryFrom($kept['best_floor']),
        ];
    }

    public function saveEnabled(UserId $owner, bool $enabled): void
    {
        $this->connection->executeStatement(
            'INSERT INTO game_settings (user_id, enabled) VALUES (?, ?)
             ON CONFLICT(user_id) DO UPDATE SET enabled = excluded.enabled',
            [$owner->value, (int) $enabled],
        );
    }

    public function saveFirstStepsHidden(UserId $owner, bool $hidden): void
    {
        $this->connection->executeStatement(
            'INSERT INTO game_settings (user_id, first_steps_hidden) VALUES (?, ?)
             ON CONFLICT(user_id) DO UPDATE SET first_steps_hidden = excluded.first_steps_hidden',
            [$owner->value, (int) $hidden],
        );
    }

    public function saveStyle(UserId $owner, ?SaverStyle $style): void
    {
        $this->change($owner, static fn(): array => ['style' => $style?->value]);
    }

    /** Savings rate aimed at, in whole percent (1 to 90); null: none chosen. */
    public function saveSavingsRateTarget(UserId $owner, ?int $percent): void
    {
        $this->change($owner, static fn(): array => ['savings_rate_target' => $percent]);
    }

    /** Floor of the pyramid of habits standing at this measure, and the highest floor ever reached. */
    public function saveFloors(UserId $owner, ?SaverStage $floor, ?SaverStage $best): void
    {
        $this->change($owner, static fn(): array => ['floor' => $floor?->value, 'best_floor' => $best?->value]);
    }

    /** @return array<string, int> best stars reached, by challenge (value of Challenge) */
    public function stars(UserId $owner): array
    {
        return array_map(static fn(array $star): int => $star['stars'], $this->kept($owner, $this->row($owner)['ciphertext'])['stars']);
    }

    /** @return array<string, int> newly claimed announcements, keyed by challenge */
    public function claimAnnouncements(UserId $owner): array
    {
        $awards = [];
        $this->change($owner, static function (array $kept) use (&$awards): array {
            $pending = array_filter($kept['stars'], static fn(array $star): bool => $star['pending'] === 1);
            $awards = array_map(static fn(array $star): int => $star['stars'], $pending);

            return ['stars' => array_merge($kept['stars'], array_map(static fn(array $star): array => ['pending' => 0] + $star, $pending))];
        });

        return $awards;
    }

    /** Keeps the stars of a challenge if they beat the best ones stored (never lowers them). */
    public function raise(UserId $owner, Challenge $challenge, int $stars, string $today): void
    {
        $this->change($owner, static fn(array $kept): array => $stars <= ($kept['stars'][$challenge->value]['stars'] ?? 0) ? [] : [
            'stars' => array_merge($kept['stars'], [$challenge->value => ['stars' => $stars, 'earned_on' => $today, 'pending' => 1]]),
        ]);
    }

    /** Encrypts the owner's row again: the current key is already open, $newKey replaces it. */
    public function reencryptAll(UserId $owner, #[\SensitiveParameter] string $newKey): void
    {
        $stored = $this->row($owner)['ciphertext'];
        if ($stored !== null) {
            $this->connection->executeStatement(
                'UPDATE game_settings SET ciphertext = ? WHERE user_id = ?',
                [Aead::seal($newKey, json_encode($this->open($owner, $stored), JSON_THROW_ON_ERROR), self::context($owner)), $owner->value],
            );
        }
    }

    /** @return array{enabled: bool, first_steps_hidden: bool, streak_stars: int, ciphertext: ?string} */
    private function row(UserId $owner): array
    {
        $row = $this->memory->get($owner, 'game_settings', fn(): array|false => $this->connection->fetchAssociative(
            'SELECT enabled, first_steps_hidden, streak_stars, ciphertext FROM game_settings WHERE user_id = ?',
            [$owner->value],
        ));

        return $row === false ? ['enabled' => true, 'first_steps_hidden' => false, 'streak_stars' => 0, 'ciphertext' => null] : [
            'enabled' => Row::int($row, 'enabled') === 1,
            'first_steps_hidden' => Row::int($row, 'first_steps_hidden') === 1,
            'streak_stars' => Row::int($row, 'streak_stars'),
            'ciphertext' => Row::nullableString($row, 'ciphertext'),
        ];
    }

    /** @return Kept */
    private function kept(UserId $owner, ?string $stored): array
    {
        if ($stored !== null && self::isClear($stored)) {
            $this->change($owner, static fn(): array => []);
        }

        return $this->open($owner, $stored);
    }

    /**
     * Changes a part of what is encrypted. The row is written only if it is still the one read: two pages open at the same
     * time never undo each other's stars.
     *
     * @param \Closure(Kept): Change $change
     */
    private function change(UserId $owner, \Closure $change): void
    {
        for ($attempt = 1; $attempt <= self::ATTEMPTS; ++$attempt) {
            $stored = $this->row($owner)['ciphertext'];
            $before = $this->open($owner, $stored);
            $kept = array_merge($before, $change($before));
            // Nothing to write, except what the migration left in clear.
            if ($kept === $before && ($stored === null || !self::isClear($stored))) {
                return;
            }
            $this->connection->executeStatement('INSERT INTO game_settings (user_id) VALUES (?) ON CONFLICT(user_id) DO NOTHING', [$owner->value]);
            $written = $this->connection->executeStatement(
                'UPDATE game_settings SET ciphertext = ?, streak_stars = ? WHERE user_id = ? AND ciphertext IS ?',
                [
                    Aead::seal($this->vault->key($owner), json_encode($kept, JSON_THROW_ON_ERROR), self::context($owner)),
                    $kept['stars'][Challenge::Streak->value]['stars'] ?? 0,
                    $owner->value,
                    $stored,
                ],
            );
            if ($written === 1) {
                return;
            }
        }

        throw new \RuntimeException('Défis modifiés au même moment par une autre page.');
    }

    /** @return Kept */
    private function open(UserId $owner, ?string $stored): array
    {
        if ($stored === null) {
            return self::NOTHING;
        }
        $data = json_decode(
            self::isClear($stored) ? $stored : Aead::open($this->vault->key($owner), $stored, self::context($owner)),
            true,
            4,
            JSON_THROW_ON_ERROR,
        );
        if (!is_array($data)) {
            throw new \UnexpectedValueException('Défis déchiffrés invalides.');
        }
        /** @var array<string, mixed> $data */
        $stars = [];
        $all = is_array($data['stars'] ?? null) ? $data['stars'] : [];
        foreach (array_keys($all) as $challenge) {
            if (is_string($challenge) && is_array($all[$challenge])) {
                /** @var array<string, mixed> $star */
                $star = $all[$challenge];
                $stars[$challenge] = ['stars' => Row::int($star, 'stars'), 'earned_on' => Row::string($star, 'earned_on'), 'pending' => Row::int($star, 'pending')];
            }
        }

        return [
            'style' => Row::nullableString($data, 'style'),
            'savings_rate_target' => Row::nullableInt($data, 'savings_rate_target'),
            'floor' => Row::nullableString($data, 'floor'),
            'best_floor' => Row::nullableString($data, 'best_floor'),
            'stars' => $stars,
        ];
    }

    /** JSON moved here in clear by the migration of 4.3.0, which has no key: encrypted at the first reading in a session. */
    private static function isClear(string $stored): bool
    {
        return str_starts_with($stored, '{');
    }

    private static function context(UserId $owner): string
    {
        return "game_settings:{$owner->value}:1";
    }
}
