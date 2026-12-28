<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * ci/start-app.sh --background (ZAP, k6, pictures): the application is ready once the address it listens on answers,
 * whatever public address DEFAULT_URI gives to its pages.
 */
final class StartAppScriptTest extends TestCase
{
    public function testWaitsForTheAddressItListensOn(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../ci/start-app.sh');

        self::assertStringContainsString("address=\"127.0.0.1:\$APP_PORT\"\n", $script);
        self::assertStringContainsString(' -S $address ', $script);
        self::assertStringContainsString("' \"http://\$address/connexion\"\n", $script);
        self::assertStringNotContainsString('$DEFAULT_URI', $script);
    }
}
