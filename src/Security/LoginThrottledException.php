<?php

declare(strict_types=1);

namespace Patrimeter\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Contracts\Translation\TranslatableInterface;

/** Attempt refused without checking: delay or lockout in progress. Can be kept in the session until the next form is shown. */
final class LoginThrottledException extends AuthenticationException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Trop de tentatives.');
    }

    /** Translated, with its data, by the page of the second factor (two_factor.html.twig). */
    #[\Override]
    public function getMessageKey(): string
    {
        return 'Trop de tentatives. %delay%';
    }

    /** @return array{'%delay%': TranslatableInterface} */
    #[\Override]
    public function getMessageData(): array
    {
        return ['%delay%' => RetryDelay::sentence($this->retryAfter)];
    }

    #[\Override]
    public function __serialize(): array
    {
        return [$this->retryAfter, parent::__serialize()];
    }

    /** @param array<mixed> $data */
    #[\Override]
    public function __unserialize(array $data): void
    {
        $this->retryAfter = isset($data[0]) && is_int($data[0]) ? $data[0] : 0;
        parent::__unserialize(isset($data[1]) && is_array($data[1]) ? $data[1] : []);
    }
}
