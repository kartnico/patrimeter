<?php

declare(strict_types=1);

namespace Patrimeter\Security\Admin;

use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The administrator of the instance, signed in on the admin firewall (/admin). Not a user: no portfolio, no ROLE_USER,
 * so no page of the application reads or changes wealth data with this account. The session keeps neither the password
 * hash nor the TOTP secret (see __serialize); the account is reloaded on each request.
 */
final class AdminUser implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const string ROLE = 'ROLE_ADMIN';

    public function __construct(
        public readonly string $uuid,
        public readonly string $login,
        private readonly ?string $passwordHash,
        public readonly string $sessionStamp,
    ) {}

    /** @return non-empty-string */
    #[\Override]
    public function getUserIdentifier(): string
    {
        return $this->login !== '' ? $this->login : throw new \LogicException('Identifiant d\'administration vide.');
    }

    /** @return list<string> */
    #[\Override]
    public function getRoles(): array
    {
        return [self::ROLE];
    }

    #[\Override]
    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    /** No sensitive data in clear is kept in the object after the sign-in. */
    #[\Override]
    #[\Deprecated]
    public function eraseCredentials(): void {}

    /** Same account, and no reset since the sign-in (app:admin:reset gives a new identifier and stamp). */
    #[\Override]
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && hash_equals($this->uuid, $user->uuid) && hash_equals($this->sessionStamp, $user->sessionStamp);
    }

    /** @return array{uuid: string, login: string, stamp: string} */
    public function __serialize(): array
    {
        return ['uuid' => $this->uuid, 'login' => $this->login, 'stamp' => $this->sessionStamp];
    }

    /** @param array{uuid: string, login: string, stamp: string} $data */
    public function __unserialize(array $data): void
    {
        $this->uuid = $data['uuid'];
        $this->login = $data['login'];
        $this->passwordHash = null;
        $this->sessionStamp = $data['stamp'];
    }
}
