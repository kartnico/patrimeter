<?php

declare(strict_types=1);

namespace Patrimeter\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;

/** Account suspended by the administrator: told only to whoever knows the password (UserChecker::checkPostAuth). */
final class AccountSuspendedException extends AuthenticationException
{
    #[\Override]
    public function getMessageKey(): string
    {
        return 'Ce compte est suspendu : adressez-vous à l\'administrateur du serveur.';
    }
}
