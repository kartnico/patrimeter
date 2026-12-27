<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Unit\Http;

use Patrimeter\Http\AgentShortcuts;
use Patrimeter\Http\PublicUrl;
use Patrimeter\Security\Api\ApiResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

/** Links that add this instance to an AI agent, in the format of each publisher (documentation read in December 2026). */
final class AgentShortcutsTest extends TestCase
{
    private const string MCP = 'https://patrimoine.example.org/mcp';

    public function testEachLinkFollowsTheFormatOfItsPublisher(): void
    {
        $shortcuts = self::shortcuts('https://patrimoine.example.org/');
        self::assertSame('https://claude.ai/customize/connectors?modal=add-custom-connector&connectorName=Patrimeter&connectorUrl=https%3A%2F%2Fpatrimoine.example.org%2Fmcp', $shortcuts->claude());

        [$address, $configuration] = explode('?', $shortcuts->vsCode(), 2);
        self::assertSame('vscode:mcp/install', $address);
        self::assertSame(['name' => 'patrimeter', 'type' => 'http', 'url' => self::MCP], json_decode(rawurldecode($configuration), true));

        [$address, $query] = explode('?', $shortcuts->cursor(), 2);
        parse_str($query, $parameters);
        self::assertSame('cursor://anysphere.cursor-deeplink/mcp/install', $address);
        self::assertSame(['name', 'config'], array_keys($parameters));
        self::assertSame('patrimeter', $parameters['name']);
        self::assertIsString($parameters['config']);
        self::assertSame(['url' => self::MCP], json_decode((string) base64_decode($parameters['config'], true), true));
        self::assertDoesNotMatchRegularExpression('/[^\x21-\x7E]|[<>"{}]/', $shortcuts->claude() . $shortcuts->vsCode() . $shortcuts->cursor(), 'addresses entirely encoded');
    }

    /** No publisher documents a link that fills the address in: the page where the user pastes it, without anything of the instance. */
    public function testChatGptAndVibeOpenThePageWhereTheAddressIsPasted(): void
    {
        $shortcuts = self::shortcuts('https://patrimoine.example.org');

        self::assertSame(['https://chatgpt.com/plugins', 'https://chat.mistral.ai/connections'], [$shortcuts->chatGpt(), $shortcuts->vibe()]);
    }

    /** @return iterable<string, array{string, bool}> address of the instance, and whether the servers of a publisher can reach it */
    public static function addresses(): iterable
    {
        yield 'on the Internet' => ['https://patrimoine.example.org', true];
        yield 'on the Internet, another port' => ['https://patrimoine.example.org:8443', true];
        yield 'public IP address' => ['https://203.0.114.7', true];
        yield 'without HTTPS' => ['http://patrimoine.example.org', false];
        yield 'this computer' => ['https://localhost', false];
        yield 'private IPv4 address' => ['https://192.168.1.20', false];
        yield 'private IPv6 address' => ['https://[fd00::20]', false];
        yield 'name of the local network' => ['https://nas.local', false];
        yield 'home network' => ['https://patrimoine.home.arpa', false];
        yield 'name without a domain' => ['https://nas', false];
        yield 'domain that only ends like a local one' => ['https://patrimoine.monlocal.fr', true];
    }

    #[DataProvider('addresses')]
    public function testAnOnlineAgentIsOfferedWhenItCanReachTheInstance(string $address, bool $offered): void
    {
        self::assertSame($offered, self::shortcuts($address)->isPublic());
    }

    private static function shortcuts(string $address): AgentShortcuts
    {
        return new AgentShortcuts(new ApiResource(new PublicUrl(self::createStub(RouterInterface::class), $address)));
    }
}
