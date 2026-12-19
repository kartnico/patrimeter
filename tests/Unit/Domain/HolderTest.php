<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Domain;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Nature;
use Patrimeter\Domain\NetWorthCalculator;
use Patrimeter\Domain\OwnershipShares;
use Patrimeter\Domain\Valuation;
use PHPUnit\Framework\TestCase;

/** Who in the household holds an account, and the part of each person in it. */
final class HolderTest extends TestCase
{
    public function testKeysAndPayloads(): void
    {
        foreach (['adulte-1', 'adulte-2', 'enfant-3', 'couple'] as $key) {
            self::assertSame($key, Holder::of($key)?->key);
        }
        foreach (['adulte-3', 'enfant-0', 'enfant-x', 'foyer', ''] as $key) {
            self::assertNull(Holder::of($key), $key);
        }
        self::assertNull(Holder::of('couple', 0), 'a part above 0');
        self::assertSame(['key' => 'couple', 'first_share' => 600_000], Holder::of('couple', 600_000)?->payload());
        self::assertSame(['key' => 'enfant-3'], Holder::ofChild(3)?->payload());
        self::assertSame(3, Holder::fromPayload(['key' => 'enfant-3'])?->child());
        self::assertNull(Holder::of('adulte-1')?->child());
        self::assertSame(500_000, Holder::fromPayload(['key' => 'couple'])?->firstShare, 'half each by default');
        foreach ([null, 'couple', ['key' => 1], ['key' => 'couple', 'first_share' => '60']] as $payload) {
            self::assertNull(Holder::fromPayload($payload));
        }
    }

    public function testPartOfEachPerson(): void
    {
        $family = new Household([1 => 'Camille', 2 => 'Sam'], [2 => 'Léa'], nextChildId: 3);
        self::assertSame(['adulte-1' => 'Camille', 'adulte-2' => 'Sam', 'enfant-2' => 'Léa'], Holder::people($family));
        $parts = static fn(?Holder $holder): array => array_map(static fn(string $person): int => Holder::partOf($holder, $family, $person), ['adulte-1', 'adulte-2', 'enfant-2']);

        self::assertSame([OwnershipShares::FULL, 0, 0], $parts(Holder::of('adulte-1')));
        self::assertSame([0, 0, OwnershipShares::FULL], $parts(Holder::of('enfant-2')));
        self::assertSame([600_000, 400_000, 0], $parts(Holder::of('couple', 600_000)));
        self::assertSame([500_000, 500_000, 0], $parts(null), 'the household: half each');
        self::assertSame([500_000, 500_000, 0], $parts(Holder::of('enfant-1')), 'a child no longer in the household');

        $alone = new Household([1 => 'Camille'], [1 => 'Léa'], nextChildId: 2);
        self::assertSame(OwnershipShares::FULL, Holder::partOf(null, $alone, 'adulte-1'));
        self::assertSame(OwnershipShares::FULL, Holder::partOf(Holder::of('couple', 300_000), $alone, 'adulte-1'), 'no couple any more');
        self::assertSame(0, Holder::partOf(Holder::of('adulte-2'), $alone, 'enfant-1'));
    }

    /** One person's net worth: their part of each account, after the household's share of a property. */
    public function testTheNetWorthOfOnePerson(): void
    {
        $family = new Household([1 => 'Camille', 2 => 'Sam']);
        $accounts = [
            new Account(1, 'Livret A', 1, 'Livret A', Level::Precaution, Nature::Asset, '2025-01-01', holder: Holder::of('adulte-1')),
            new Account(2, 'PEA', 2, 'PEA', Level::Actions, Nature::Asset, '2025-01-01', holder: Holder::of('adulte-2')),
            new Account(3, 'Maison', 3, 'Maison', Level::Residence, Nature::Asset, '2025-01-01', holder: Holder::of('couple', 600_000)),
            new Account(4, 'Compte courant', 4, 'Compte courant', Level::Precaution, Nature::Asset, '2025-01-01'),
        ];
        $valuation = new Valuation([1 => ['2026-11' => 10_000_00], 2 => ['2026-11' => 20_000_00], 3 => ['2026-11' => 300_000_00], 4 => ['2026-11' => 1_000_01]]);
        $shares = new OwnershipShares([3 => ['2025-01' => 500_000]]);
        $month = Month::fromString('2026-11');

        $household = (new NetWorthCalculator($accounts, $valuation, $shares))->snapshot($month);
        self::assertSame(10_000_00 + 20_000_00 + 150_000_00 + 1_000_01, $household->net());
        $camille = (new NetWorthCalculator($accounts, $valuation, $shares, Holder::parts($accounts, $family, 'adulte-1')))->snapshot($month);
        self::assertSame(10_000_00 + 90_000_00 + 500_01, $camille->net(), 'Livret A, 60 % of the half of the house, half of the current account rounded');
        self::assertSame(3, $camille->enteredCount, 'the PEA left out');
        self::assertTrue($camille->level(Level::Actions)->isEmpty());
    }
}
