<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Command\AuthSecretsRotateCommand;
use Patrimeter\Infrastructure\Persistence\AdminRepository;
use Patrimeter\Infrastructure\Persistence\InstanceSettingRepository;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\Admin\AdminAccounts;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\Admin\AdminUser;
use Patrimeter\Security\AuthSecrets;
use Patrimeter\Tests\Support\TestAdmin;
use Patrimeter\Tests\Support\TestUsers;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/** Rotation of AUTH_SECRET_KEY: TOTP secrets encrypted again with the new key, old key required. */
final class AuthSecretsRotateCommandTest extends KernelTestCase
{
    /** Test key of .env.test (32 zero bytes). */
    private const string TEST_KEY = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';

    public function testTotpSecretsAreReencryptedWithTheNewKey(): void
    {
        self::bootKernel();
        $id = TestUsers::create(static::getContainer(), 'rotation@example.test');
        $newKey = base64_encode(random_bytes(32));
        $users = static::getContainer()->get(UserRepository::class);

        $tester = new CommandTester(self::command(new AuthSecrets($newKey, 'test', self::TEST_KEY), $users));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('rechiffré', $tester->getDisplay());

        $stored = $users->totpSecrets()[$id->value];
        self::assertSame(TestUsers::TOTP_SECRET, (new AuthSecrets($newKey, 'test'))->decryptTotpSecret($id, $stored));
        $this->expectException(\UnexpectedValueException::class);
        (new AuthSecrets(self::TEST_KEY, 'test'))->decryptTotpSecret($id, $stored);
    }

    public function testRotationNeedsThePreviousKey(): void
    {
        self::bootKernel();
        $users = static::getContainer()->get(UserRepository::class);

        $tester = new CommandTester(self::command(new AuthSecrets(self::TEST_KEY, 'test'), $users));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('AUTH_SECRET_KEY_PREVIOUS', $tester->getDisplay());
    }

    /** The command with the admin services bound to the same keys. */
    private static function command(AuthSecrets $secrets, UserRepository $users): AuthSecretsRotateCommand
    {
        $container = static::getContainer();
        $admins = $container->get(AdminRepository::class);
        $clock = $container->get(ClockInterface::class);
        $hashers = $container->get(PasswordHasherFactoryInterface::class);

        $settings = new InstanceSettings($container->get(\Doctrine\DBAL\Connection::class), $container->get(InstanceSettingRepository::class), $secrets, $clock);

        return new AuthSecretsRotateCommand($secrets, $users, new AdminAccounts($admins, $secrets, $hashers, $clock), new AdminJournal($admins, $secrets, $clock, $container->get(\Symfony\Component\HttpFoundation\RequestStack::class)), $settings);
    }

    public function testTheAdminAccountAndJournalAreReencryptedToo(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $secret = TestAdmin::create($container);
        $container->get(AdminJournal::class)->record(AdminJournal::USER_CREATED, 'someone@example.test');
        self::assertNull($container->get(InstanceSettings::class)->save('MAIL_FROM', 'Patrimeter <alertes@example.test>'));
        $newKey = base64_encode(random_bytes(32));

        $tester = new CommandTester(self::command(new AuthSecrets($newKey, 'test', self::TEST_KEY), $container->get(UserRepository::class)));
        self::assertSame(Command::SUCCESS, $tester->execute([]));

        $rotated = new AuthSecrets($newKey, 'test');
        $journal = new AdminJournal($container->get(AdminRepository::class), $rotated, $container->get(ClockInterface::class), $container->get(\Symfony\Component\HttpFoundation\RequestStack::class));
        self::assertSame('someone@example.test', $journal->latest()[0]['target']);
        $settings = new InstanceSettings($container->get(\Doctrine\DBAL\Connection::class), $container->get(InstanceSettingRepository::class), $rotated, $container->get(ClockInterface::class));
        self::assertSame('Patrimeter <alertes@example.test>', $settings->override('MAIL_FROM'));
        $accounts = new AdminAccounts($container->get(AdminRepository::class), $rotated, $container->get(PasswordHasherFactoryInterface::class), $container->get(ClockInterface::class));
        $uuid = $container->get(AdminRepository::class)->account()['uuid'] ?? '';
        self::assertTrue($accounts->verifyLoginCode(new AdminUser($uuid, TestAdmin::LOGIN, null, 'x'), TestUsers::totpCode($container, 0, $secret)));
    }
}
