<?php

declare(strict_types=1);

namespace Patrimeter\Security\Admin;

use Patrimeter\Infrastructure\Persistence\AdminRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Admin account of the admin firewall: only once the wizard has confirmed its TOTP, found by its login (case ignored).
 *
 * @implements UserProviderInterface<AdminUser>
 */
final class AdminProvider implements UserProviderInterface
{
    public function __construct(private readonly AdminRepository $admins) {}

    #[\Override]
    public function loadUserByIdentifier(string $identifier): AdminUser
    {
        $account = $this->admins->account();
        if ($account === null || $account['totp_confirmed_at'] === null || !hash_equals($account['login'], mb_strtolower(trim($identifier)))) {
            throw new UserNotFoundException();
        }

        return new AdminUser($account['uuid'], $account['login'], $account['password_hash'], $account['session_stamp']);
    }

    #[\Override]
    public function refreshUser(UserInterface $user): AdminUser
    {
        if (!$user instanceof AdminUser) {
            throw new UnsupportedUserException();
        }
        $admin = $this->loadUserByIdentifier($user->login);
        if (!hash_equals($admin->uuid, $user->uuid)) {
            throw new UserNotFoundException();
        }

        return $admin;
    }

    #[\Override]
    public function supportsClass(string $class): bool
    {
        return $class === AdminUser::class;
    }
}
