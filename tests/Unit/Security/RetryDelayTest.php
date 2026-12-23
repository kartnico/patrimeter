<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Security;

use Patrimeter\Security\RetryDelay;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\Translation\IdentityTranslator;

final class RetryDelayTest extends TestCase
{
    /** Rounded up: never one second too few to wait; one second at least, even once the time is over. */
    public function testSeconds(): void
    {
        self::assertSame(101, RetryDelay::seconds(self::limitFor(100.99)));
        self::assertSame(1, RetryDelay::seconds(self::limitFor(-5.0)));
    }

    public function testSentence(): void
    {
        self::assertSame('Réessayez dans 1 seconde.', RetryDelay::sentence(1)->trans(self::french()));
        self::assertSame('Réessayez dans 30 secondes.', RetryDelay::sentence(30)->trans(self::french()));
        self::assertSame('Réessayez dans 119 secondes.', RetryDelay::sentence(119)->trans(self::french()));
        self::assertSame('Réessayez dans 2 minutes.', RetryDelay::sentence(120)->trans(self::french()));
        self::assertSame('Réessayez dans 15 minutes.', RetryDelay::sentence(870)->trans(self::french()));
    }

    private static function limitFor(float $seconds): RateLimit
    {
        $retryAfter = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', microtime(true) + $seconds));
        self::assertNotFalse($retryAfter);

        return new RateLimit(0, $retryAfter, false, 5);
    }

    private static function french(): IdentityTranslator
    {
        $translator = new IdentityTranslator();
        $translator->setLocale('fr');

        return $translator;
    }
}
