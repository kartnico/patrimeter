<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Mail;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;

/**
 * Builds the address (DSN) of the email transport from simple variables, without any encoding to do by hand:
 * `%env(smtp_dsn:SMTP_HOST)%`.
 *
 * - SMTP_HOST empty: no sending ("null" transport), useful in development and in tests.
 * - SMTP_ENCRYPTION: `starttls` (default, port 587, encryption required), `tls` (encryption from the connection,
 *   port 465) or `none` (trusted local relay, port 25).
 * - SMTP_PORT, SMTP_USER, SMTP_PASSWORD: optional.
 */
final class SmtpDsnEnvVarProcessor implements EnvVarProcessorInterface
{
    private const array DEFAULT_PORTS = ['starttls' => 587, 'tls' => 465, 'none' => 25];

    #[\Override]
    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        // Same reading as InstanceSettings::smtpEnabled(): absent, sending is on; empty or "false", it is off.
        $enabled = self::enabled($getEnv);
        if ($enabled !== null && !filter_var($enabled, FILTER_VALIDATE_BOOL)) {
            return 'null://null';
        }

        return self::dsn(self::read($getEnv, $name), self::read($getEnv, 'SMTP_ENCRYPTION'), self::read($getEnv, 'SMTP_PORT'), self::read($getEnv, 'SMTP_USER'), self::read($getEnv, 'SMTP_PASSWORD'));
    }

    /** Address of the transport from the simple settings (also for the values saved in the administration). */
    public static function dsn(string $host, string $encryption, string $port, string $user, #[\SensitiveParameter] string $password): string
    {
        $host = trim($host);
        if ($host === '') {
            return 'null://null';
        }
        $encryption = trim($encryption) === '' ? 'starttls' : strtolower(trim($encryption));
        if (!isset(self::DEFAULT_PORTS[$encryption])) {
            throw new RuntimeException('SMTP_ENCRYPTION : valeur attendue « starttls », « tls » ou « none ».');
        }
        $port = trim($port);
        if ($port !== '' && preg_match('/\A\d{1,5}\z/', $port) !== 1) {
            throw new RuntimeException('SMTP_PORT : numéro de port attendu.');
        }
        $user = trim($user);
        $credentials = $user === '' ? '' : rawurlencode($user) . ':' . rawurlencode($password) . '@';

        return sprintf(
            '%s://%s%s:%s%s',
            $encryption === 'tls' ? 'smtps' : 'smtp',
            $credentials,
            self::host($host),
            $port === '' ? self::DEFAULT_PORTS[$encryption] : $port,
            match ($encryption) {
                'starttls' => '?require_tls=true',
                'none' => '?auto_tls=false',
                default => '',
            },
        );
    }

    /**
     * Host of the DSN: an IPv6 address between brackets, as written in an address (Symfony's Dsn does not decode the
     * host: an encoded one could never be reached); an IPv4 address as is; any other name percent-encoded, so that a
     * value of the environment file cannot change the structure of the DSN.
     */
    private static function host(string $host): string
    {
        $bare = str_starts_with($host, '[') && str_ends_with($host, ']') ? substr($host, 1, -1) : $host;
        if (filter_var($bare, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return '[' . $bare . ']';
        }

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $host : rawurlencode($host);
    }

    /** @return array<string, string> */
    #[\Override]
    public static function getProvidedTypes(): array
    {
        return ['smtp_dsn' => 'string'];
    }

    /** SMTP_ENABLED as written, null when the environment does not define it. */
    private static function enabled(\Closure $getEnv): ?string
    {
        try {
            /** @var mixed $value any value of the environment */
            $value = $getEnv('SMTP_ENABLED');
        } catch (EnvNotFoundException) {
            return null;
        }

        return $value === null ? null : self::text($value);
    }

    private static function read(\Closure $getEnv, string $name): string
    {
        return self::text($getEnv($name));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
