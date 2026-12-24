<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Twig;

use Patrimeter\Twig\BrowserExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/** Browser and system of the lists of sessions, in plain words. */
final class BrowserExtensionTest extends TestCase
{
    #[DataProvider('userAgents')]
    public function testABrowserIsNamedWithItsSystem(?string $userAgent, string $name): void
    {
        self::assertSame($name, (new BrowserExtension(new IdentityTranslator()))->name($userAgent));
    }

    /** @return iterable<string, array{?string, string}> */
    public static function userAgents(): iterable
    {
        $iPhone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko)';
        $windows = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)';
        $chrome = 'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0';
        yield 'Edge on an iPhone' => ["$iPhone Version/26.0 EdgiOS/157.0.0.0 Mobile/15E148 Safari/605.1.15", 'Edge sur iPhone'];
        yield 'Safari on an iPhone' => ["$iPhone Version/26.1 Mobile/15E148 Safari/604.1", 'Safari sur iPhone'];
        yield 'application installed on an iPhone' => ["$iPhone Mobile/15E148", 'iPhone'];
        yield 'Safari on a Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.1 Safari/605.1.15', 'Safari sur Mac'];
        yield 'Edge on Windows' => ["$windows $chrome Safari/537.36 Edg/157.0.0.0", 'Edge sur Windows'];
        yield 'Firefox on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:157.0) Gecko/20100101 Firefox/157.0', 'Firefox sur Windows'];
        yield 'Chrome on Android' => ["Mozilla/5.0 (Linux; Android 10; K) $chrome Mobile Safari/537.36", 'Chrome sur Android'];
        yield 'Samsung Internet' => ["Mozilla/5.0 (Linux; Android 16; SAMSUNG SM-S931B) SamsungBrowser/29.0 $chrome Mobile Safari/537.36", 'Samsung Internet sur Android'];
        yield 'Chrome on Linux' => ["Mozilla/5.0 (X11; Linux x86_64) $chrome Safari/537.36", 'Chrome sur Linux'];
        yield 'script' => ['curl/8.14.1', 'curl/8.14.1'];
        yield 'none' => [null, '—'];
    }
}
