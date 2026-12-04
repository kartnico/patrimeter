<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Support;

use Patrimeter\Security\Admin\AdminAccounts;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Admin account of the tests, created as the wizard does (setup, then a first TOTP code). */
final class TestAdmin
{
    public const string LOGIN = 'admin';
    public const string PASSWORD = 'une phrase de passe d\'administration';

    /** @return non-empty-string the TOTP secret of the admin */
    public static function create(ContainerInterface $container): string
    {
        $accounts = self::get($container, AdminAccounts::class, AdminAccounts::class);
        $code = $accounts->issueSetupCode() ?? throw new \LogicException('Compte d\'administration déjà créé.');
        $uuid = $accounts->startSetup(self::LOGIN, self::PASSWORD, $code) ?? throw new \LogicException('Compte d\'administration déjà créé.');
        $secret = (string) $accounts->pendingSecret($uuid);
        if ($secret === '' || !$accounts->confirmSetup($uuid, TestUsers::totpCode($container, 0, $secret))) {
            throw new \LogicException('Compte d\'administration non confirmé.');
        }
        // The code of the wizard is spent: the next sign-in needs the next time step.
        self::get($container, 'clock', MockClock::class)->sleep(30);

        return $secret;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function get(ContainerInterface $container, string $id, string $class): object
    {
        $service = $container->get($id);
        if (!$service instanceof $class) {
            throw new \LogicException("Service $id indisponible");
        }

        return $service;
    }
}
