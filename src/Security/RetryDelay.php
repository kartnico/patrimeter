<?php

declare(strict_types=1);

namespace Patrimeter\Security;

use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\Translation\TranslatableMessage;

/** Waiting time before a new attempt, and its wording (translated on display). */
final class RetryDelay
{
    private const int SECONDS_PER_MINUTE = 60;
    private const int MINUTES_THRESHOLD = 120;

    /** Of an exhausted limiter, rounded up to the next second, one at least: never one second too few to wait. */
    public static function seconds(RateLimit $limit): int
    {
        return max(1, (int) ceil((float) $limit->getRetryAfter()->format('U.u') - microtime(true)));
    }

    /** "Réessayez dans 4 secondes." or "Réessayez dans 15 minutes." */
    public static function sentence(int $seconds): TranslatableMessage
    {
        if ($seconds >= self::MINUTES_THRESHOLD) {
            return new TranslatableMessage('Réessayez dans %count% minutes.', ['%count%' => (int) ceil($seconds / self::SECONDS_PER_MINUTE)]);
        }

        return new TranslatableMessage('Réessayez dans %count% seconde.|Réessayez dans %count% secondes.', ['%count%' => $seconds]);
    }
}
