<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Infrastructure;

use Patrimeter\Application\Carbure\CarbureLink;
use Patrimeter\Application\Carbure\CarbureUnavailable;
use Patrimeter\Infrastructure\Carbure\CarbureClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The address of a Carbure instance comes from the user: never this machine nor a link-local address. */
final class CarbureClientTest extends TestCase
{
    private const string TOKEN = 'cbt_jetondetestjetondetest1234';
    private const string ANSWER = '{"jsonrpc":"2.0","id":1,"result":{"content":[{"type":"text","text":"{\"categories\":[]}"}],"isError":false}}';

    /** @var list<string> */
    private array $called = [];

    /** @return iterable<string, array{string}> */
    public static function localAddresses(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1:8080'];
        yield 'loopback by name' => ['http://localhost:3000'];
        yield 'subdomain of localhost' => ['http://carbure.localhost'];
        yield 'IPv6 loopback' => ['http://[::1]:3000'];
        yield 'IPv4-mapped loopback' => ['http://[::ffff:127.0.0.1]'];
        yield 'cloud metadata' => ['http://169.254.169.254'];
        yield 'unspecified' => ['http://0.0.0.0:3000'];
    }

    #[DataProvider('localAddresses')]
    public function testAnAddressOfThisMachineIsRefusedBeforeAnyRequest(string $url): void
    {
        $client = $this->client('');

        $this->expectExceptionObject(new CarbureUnavailable(CarbureUnavailable::HOST_NOT_ALLOWED));
        try {
            $client->call(new CarbureLink($url, self::TOKEN), 'list_categories');
        } finally {
            self::assertSame([], $this->called);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function writtenOtherwise(): iterable
    {
        yield 'short form' => ['http://127.1:3000'];
        yield 'decimal form' => ['http://2130706433:3000'];
    }

    /** A name or a form that resolves to this machine reaches the guarded client, which refuses it after resolution. */
    #[DataProvider('writtenOtherwise')]
    public function testAnAddressThatResolvesToThisMachineIsRefused(string $url): void
    {
        $client = $this->client('');

        $this->expectExceptionObject(new CarbureUnavailable(CarbureUnavailable::UNREACHABLE));
        try {
            $client->call(new CarbureLink($url, self::TOKEN), 'list_categories');
        } finally {
            self::assertSame([], $this->called);
        }
    }

    public function testTheLocalNetworkStaysReachable(): void
    {
        self::assertSame(['categories' => []], $this->client('')->call(new CarbureLink('http://192.168.1.20:3000', self::TOKEN), 'list_categories'));
        self::assertSame(['guarded http://192.168.1.20:3000/api/mcp'], $this->called);
    }

    public function testAHostNamedByTheAdministratorMayBeThisMachine(): void
    {
        $client = $this->client(' LocalHost , carbure.example ');

        self::assertSame(['categories' => []], $client->call(new CarbureLink('http://localhost:3000', self::TOKEN), 'list_categories'));
        self::assertSame(['trusted http://localhost:3000/api/mcp'], $this->called);
    }

    private function client(string $allowedHosts): CarbureClient
    {
        $answer = fn(string $name): \Closure => function (string $method, string $url) use ($name): MockResponse {
            $this->called[] = "$name $url";

            return new MockResponse(self::ANSWER);
        };

        return new CarbureClient(
            new NoPrivateNetworkHttpClient(new MockHttpClient($answer('guarded')), CarbureClient::LOCAL_SUBNETS),
            new MockHttpClient($answer('trusted')),
            $allowedHosts,
        );
    }
}
