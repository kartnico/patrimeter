<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Patrimeter\Infrastructure\Persistence\AdminRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Setup code of the administration: printed on demand on the console; at the container's start (--hint, whose output is
 * the log), only the command to run, never a code (regression of the 3.14.0 review).
 */
final class AdminSetupCodeCommandTest extends KernelTestCase
{
    public function testTheContainerStartPrintsTheCommandAndNoCode(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:admin:setup-code'));
        $tester->execute(['--hint' => true]);

        self::assertStringContainsString('patrimeter-console app:admin:setup-code', $tester->getDisplay());
        self::assertDoesNotMatchRegularExpression('/[2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4}/', $tester->getDisplay());
        self::assertNull(self::getContainer()->get(AdminRepository::class)->setupCode(), 'no code issued');
    }

    public function testTheConsolePrintsANewCode(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:admin:setup-code'));
        $tester->execute([]);

        self::assertMatchesRegularExpression('/[2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4}/', $tester->getDisplay());
        self::assertNotNull(self::getContainer()->get(AdminRepository::class)->setupCode());
    }
}
