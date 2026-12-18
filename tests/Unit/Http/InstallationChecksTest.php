<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Http;

use Patrimeter\Http\InstallationChecks;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;

final class InstallationChecksTest extends TestCase
{
    public function testHttpsIsRight(): void
    {
        $check = InstallationChecks::https(Request::create('https://patrimeter.example/installation'));

        self::assertTrue($check['ok']);
        self::assertSame('https', $check['value']);
    }

    public function testPlainHttpAsksForACertificateOrAProxy(): void
    {
        $check = InstallationChecks::https(Request::create('http://patrimeter.example/installation'));

        self::assertFalse($check['ok']);
        self::assertStringContainsString('configurez un certificat ou un proxy inverse', self::message($check['detail']));
    }

    public function testAProxyThatServesHttpsWithoutBeingTrustedIsNamed(): void
    {
        $request = Request::create('http://patrimeter.example/installation', server: ['REMOTE_ADDR' => '192.168.2.1', 'HTTP_X_FORWARDED_PROTO' => 'https']);
        $check = InstallationChecks::https($request);

        self::assertFalse($check['ok']);
        self::assertInstanceOf(TranslatableMessage::class, $check['detail']);
        self::assertStringContainsString('TRUSTED_PROXIES', $check['detail']->getMessage());
        self::assertSame(['%address%' => '192.168.2.1'], $check['detail']->getParameters());
    }

    private static function message(mixed $detail): string
    {
        self::assertInstanceOf(TranslatableMessage::class, $detail);

        return $detail->getMessage();
    }
}
