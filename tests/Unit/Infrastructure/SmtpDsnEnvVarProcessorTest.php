<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Infrastructure;

use Patrimeter\Infrastructure\Mail\SmtpDsnEnvVarProcessor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;

final class SmtpDsnEnvVarProcessorTest extends TestCase
{
    public function testEmptyHostDisablesSending(): void
    {
        self::assertSame('null://null', self::dsn([]));
        self::assertSame('null://null', self::dsn(['SMTP_ENABLED' => 'false', 'SMTP_HOST' => 'smtp.example.fr']));
    }

    public function testSmtpEnabledIsReadAsTheAdministrationReadsIt(): void
    {
        // Absent: sending on. Empty: off, as InstanceSettings::smtpEnabled() and the administration's switch say.
        self::assertSame('smtp://smtp.example.fr:587?require_tls=true', self::dsn(['SMTP_HOST' => 'smtp.example.fr']));
        self::assertSame('null://null', self::dsn(['SMTP_ENABLED' => '', 'SMTP_HOST' => 'smtp.example.fr']));
        self::assertSame('smtp://smtp.example.fr:587?require_tls=true', self::dsn(['SMTP_ENABLED' => 'on', 'SMTP_HOST' => 'smtp.example.fr']));
        $missing = static fn(string $name): string => match ($name) {
            'SMTP_ENABLED' => throw new EnvNotFoundException($name),
            'SMTP_HOST' => 'smtp.example.fr',
            default => '',
        };
        self::assertSame('smtp://smtp.example.fr:587?require_tls=true', (new SmtpDsnEnvVarProcessor())->getEnv('smtp_dsn', 'SMTP_HOST', $missing));
    }

    public function testStartTlsIsTheDefaultAndRequired(): void
    {
        self::assertSame('smtp://smtp.example.fr:587?require_tls=true', self::dsn(['SMTP_HOST' => 'smtp.example.fr']));
    }

    public function testImplicitTlsAndPlainRelay(): void
    {
        self::assertSame('smtps://smtp.example.fr:465', self::dsn(['SMTP_HOST' => 'smtp.example.fr', 'SMTP_ENCRYPTION' => 'TLS']));
        self::assertSame('smtp://localhost:1025?auto_tls=false', self::dsn(['SMTP_HOST' => 'localhost', 'SMTP_PORT' => '1025', 'SMTP_ENCRYPTION' => 'none']));
    }

    /** Regression: an IPv6 relay accepted by the settings was percent-encoded into a host nobody could reach. */
    public function testIpAddressesStayReachable(): void
    {
        self::assertSame('smtp://[fd00::25]:587?require_tls=true', self::dsn(['SMTP_HOST' => '[fd00::25]']));
        self::assertSame('smtp://[fd00::25]:587?require_tls=true', self::dsn(['SMTP_HOST' => 'fd00::25']));
        self::assertSame('smtp://192.0.2.25:25?auto_tls=false', self::dsn(['SMTP_HOST' => '192.0.2.25', 'SMTP_PORT' => '25', 'SMTP_ENCRYPTION' => 'none']));
        self::assertSame('smtp://smtp.example.fr%3Fauto_tls%3Dfalse:587?require_tls=true', self::dsn(['SMTP_HOST' => 'smtp.example.fr?auto_tls=false']), 'a name cannot change the DSN');
        self::assertSame('[fd00::25]', \Symfony\Component\Mailer\Transport\Dsn::fromString(self::dsn(['SMTP_HOST' => 'fd00::25']))->getHost());
    }

    public function testCredentialsAreUrlEncoded(): void
    {
        self::assertSame(
            'smtp://patrimeter%40example.fr:p%40ss%3Aw%2Frd%20%21@smtp.example.fr:2525?require_tls=true',
            self::dsn(['SMTP_HOST' => 'smtp.example.fr', 'SMTP_PORT' => '2525', 'SMTP_USER' => 'patrimeter@example.fr', 'SMTP_PASSWORD' => 'p@ss:w/rd !']),
        );
    }

    public function testInvalidEncryptionIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        self::dsn(['SMTP_HOST' => 'smtp.example.fr', 'SMTP_ENCRYPTION' => 'ssl3']);
    }

    public function testInvalidPortIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        self::dsn(['SMTP_HOST' => 'smtp.example.fr', 'SMTP_PORT' => '25; rm']);
    }

    public function testProvidesTheSmtpDsnPrefix(): void
    {
        self::assertSame(['smtp_dsn' => 'string'], SmtpDsnEnvVarProcessor::getProvidedTypes());
    }

    /** @param array<string, string> $env */
    private static function dsn(array $env): string
    {
        return (new SmtpDsnEnvVarProcessor())->getEnv('smtp_dsn', 'SMTP_HOST', static fn(string $name): ?string => $env[$name] ?? null);
    }
}
