<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Patrimeter\Application\AccountKind;
use Patrimeter\Application\PropertyPortfolio;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Nature;
use Patrimeter\Infrastructure\Persistence\AccountTypeRepository;
use Patrimeter\Twig\Icons;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Every account type of the database is found where a user looks for it. */
final class AccountKindTest extends KernelTestCase
{
    public function testEveryTypeBelongsToOneKind(): void
    {
        $kinds = array_merge(...array_map(static fn(AccountKind $kind): array => $kind->types(), AccountKind::cases()));
        $types = array_column(self::types(), 'code');

        self::assertSame($kinds, array_unique($kinds), 'one kind for a type');
        // These two say nothing by themselves: "Autre" shows every type, with the level and the nature to choose.
        self::assertEqualsCanonicalizing(['autre_actif', 'autre_passif'], array_values(array_diff($types, $kinds)), 'a type added by a migration needs its kind');
        self::assertSame([], array_values(array_diff($kinds, $types)));
        self::assertSame(AccountKind::Savings, AccountKind::of('lep'));
        self::assertSame(AccountKind::Other, AccountKind::of('autre_actif'));
    }

    public function testAKindHoldsTypesOfOneForm(): void
    {
        foreach (AccountKind::cases() as $kind) {
            self::assertArrayHasKey($kind->icon(), Icons::PATHS, $kind->value);
            $types = $kind->among(self::types());
            self::assertSame($kind->types(), array_column($types, 'code'), 'in its own order');
            self::assertLessThanOrEqual(1, count(array_unique(array_column($types, 'nature'))), "$kind->value: assets or loans");
            foreach ($types as $type) {
                self::assertSame($kind->isProperty(), PropertyPortfolio::isPropertyKind(Level::from($type['default_level']), Nature::from($type['nature'])), $type['code']);
            }
        }
    }

    public function testTheNameOfATypeLeavesOutItsBrackets(): void
    {
        self::assertSame('Résidence principale', AccountKind::nameOf('Résidence principale (valeur du bien)'));
        self::assertSame('Livret A', AccountKind::nameOf('Livret A'));
        self::assertSame('Prêt (ancien) de Léa', AccountKind::nameOf('Prêt (ancien) de Léa'));
    }

    /** @return list<array{id: int, code: string, label: string, default_level: string, nature: string}> */
    private static function types(): array
    {
        return self::getContainer()->get(AccountTypeRepository::class)->all();
    }
}
