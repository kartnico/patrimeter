<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Subscription;

use Patrimeter\Subscription\ActivationKey;
use Patrimeter\Tests\Support\FakeStripe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActivationKeyTest extends TestCase
{
    /** Public half of the key that signs the activation keys of the tests (FakeStripe::activationKey). */
    private const string PUBLIC_KEY = 'iojj3XQJ8ZX9UtstPLpdcspnCb8dlBIb83SIAbQPb1w=';

    /** Example shared with the site of Patrimeter, which signs the keys sold: the format never changes. */
    private const string EXAMPLE = 'PMT1.eyJkb21haW4iOiJwYXRyaW1vaW5lLmV4YW1wbGUub3JnIiwic2VyaWFsIjoiMDEyMzQ1Njc4OSIsImlzc3VlZCI6IjIwMjYtMTItMjMifQ.6t7Xd6mH7sYO2XCjU7j1IlLlruVl-O5ZKDMjf9lI0nzWke9oeTHKFeD8StlNlITiYHrIKV3AYnZfFhE1TNLIAg';

    public function testAKeyIsForOneDomainOnly(): void
    {
        self::assertSame(self::EXAMPLE, FakeStripe::activationKey('patrimoine.example.org'));
        $key = ActivationKey::read(' ' . self::EXAMPLE . "\n", self::PUBLIC_KEY);
        self::assertNotNull($key);
        self::assertSame(['patrimoine.example.org', '0123456789', '2026-12-23'], [$key->domain, $key->serial, $key->issued]);
        self::assertTrue($key->covers('Patrimoine.example.org'));
        self::assertFalse($key->covers('example.org'));
        self::assertFalse($key->covers('autre.patrimoine.example.org'));
        self::assertFalse($key->covers(''));
    }

    #[DataProvider('invalidKeys')]
    public function testAnyOtherKeyIsRefused(string $key): void
    {
        self::assertNull(ActivationKey::read($key, self::PUBLIC_KEY));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'cut' => [substr(self::EXAMPLE, 0, -1)];
        yield 'another domain, same signature' => ['PMT1.' . rtrim(strtr(base64_encode('{"domain":"autre.example.org","serial":"0123456789","issued":"2026-12-23"}'), '+/', '-_'), '=') . substr(self::EXAMPLE, (int) strrpos(self::EXAMPLE, '.'))];
        yield 'another format' => ['PMT2' . substr(self::EXAMPLE, 4)];
    }

    public function testAKeySignedByAnyoneElseIsRefused(): void
    {
        $other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair(str_repeat("\x02", SODIUM_CRYPTO_SIGN_SEEDBYTES))));
        self::assertNull(ActivationKey::read(self::EXAMPLE, $other));
        self::assertNull(ActivationKey::read(self::EXAMPLE, 'not a key'));
    }

    /** The key shipped is a real one, and not the one of the tests. */
    public function testThePublicKeyShippedIsThatOfThePublisher(): void
    {
        $services = (string) file_get_contents(__DIR__ . '/../../../config/services.yaml');
        self::assertSame(2, preg_match_all("/app\\.subscription\\.public_key: '([^']+)'/", $services, $keys));
        self::assertSame(self::PUBLIC_KEY, $keys[1][1]);
        self::assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen((string) base64_decode($keys[1][0], true)));
        self::assertNull(ActivationKey::read(self::EXAMPLE, $keys[1][0]));
    }
}
