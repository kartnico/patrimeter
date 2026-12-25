<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Patrimeter\Domain\UserId;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\Service\ResetInterface;

/**
 * What the repositories have read and decrypted during the request: a page needs the same accounts, balances or budget in
 * several places. Emptied as soon as anything is written (ForgetOnWrite) and between two requests: never out of date.
 */
final class ReadMemory implements ResetInterface
{
    private readonly ArrayAdapter $values;

    public function __construct()
    {
        // Kept as they are: arrays and immutable objects.
        $this->values = new ArrayAdapter(storeSerialized: false);
    }

    /**
     * @template T
     *
     * @param string        $what table read, and what else the reading depends on
     * @param \Closure(): T $read
     *
     * @return T
     */
    public function get(UserId $owner, string $what, \Closure $read): mixed
    {
        return $this->values->get("$what.$owner->value", static fn(): mixed => $read());
    }

    #[\Override]
    public function reset(): void
    {
        $this->values->clear();
    }
}
