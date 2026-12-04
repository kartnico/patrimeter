<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Patrimeter\Infrastructure\Persistence\InstanceSettingRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Key rotation of the settings: a ciphertext is replaced only if it is still the one read, so that a setting changed or
 * removed in the administration during the rotation keeps its newer state (regression of the 3.14.0 review).
 */
final class InstanceSettingRotationTest extends KernelTestCase
{
    public function testAChangedOrRemovedSettingIsNotOverwritten(): void
    {
        self::bootKernel();
        $repository = static::getContainer()->get(InstanceSettingRepository::class);
        $repository->save('MAIL_FROM', 'v1.ancien', 1);
        $repository->save('ADMIN_EMAIL', 'v1.ancien', 1);

        // Changed by the administration after the rotation read it.
        $repository->save('MAIL_FROM', 'v1.nouveau', 2);
        self::assertFalse($repository->replace('MAIL_FROM', 'v1.ancien', 'v1.rechiffre'));
        self::assertSame('v1.nouveau', $repository->all()['MAIL_FROM']);

        // Removed (back to the environment) after the rotation read it.
        $repository->delete('ADMIN_EMAIL');
        self::assertFalse($repository->replace('ADMIN_EMAIL', 'v1.ancien', 'v1.rechiffre'));
        self::assertArrayNotHasKey('ADMIN_EMAIL', $repository->all());

        self::assertTrue($repository->replace('MAIL_FROM', 'v1.nouveau', 'v1.rechiffre'));
    }
}
