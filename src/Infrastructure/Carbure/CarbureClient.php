<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Carbure;

use Patrimeter\Application\Carbure\CarbureLink;
use Patrimeter\Application\Carbure\CarbureUnavailable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client of Carbure's MCP server (https://github.com/carbure-org/Carbure): JSON-RPC 2.0 POST "tools/call" on
 * <instance>/api/mcp, with the user's API token; read-only tools (list_categories, get_budget). Carbure's server has
 * no session: each call stands alone.
 *
 * Defences against requests forged towards the inside (the address comes from the user): a single path called
 * (/api/mcp), with POST, without redirection, bounded delay and answer size, and never the answer sent back as is
 * (CarbureUnavailable only carries fixed reasons). The local network stays allowed (Carbure often runs on a NAS), but
 * not this machine nor the link-local addresses (cloud metadata), even through a name: only a host that
 * CARBURE_ALLOWED_HOSTS names reaches them. Host restrictions: CarbureBudget.
 */
final class CarbureClient
{
    /**
     * Addresses never called for a host that CARBURE_ALLOWED_HOSTS does not name: this machine, unspecified and
     * link-local addresses (169.254.169.254 serves the metadata of cloud instances), IPv4-mapped forms included.
     */
    public const array LOCAL_SUBNETS = [
        '127.0.0.0/8', '0.0.0.0/8', '169.254.0.0/16',
        '::1/128', '::/128', 'fe80::/10', '::ffff:127.0.0.0/104', '::ffff:0.0.0.0/104', '::ffff:169.254.0.0/112', 'fd00:ec2::254/128',
    ];
    private const int MAX_BYTES = 1_048_576;
    private const string PROTOCOL_VERSION = '2025-06-18';

    /** @var list<string> */
    private readonly array $namedHosts;

    /**
     * @param HttpClientInterface $http    client refusing the LOCAL_SUBNETS, after name resolution as well
     * @param HttpClientInterface $trusted client without restriction, for the hosts named by the administrator
     */
    public function __construct(
        #[Autowire(service: 'patrimeter.carbure_http_client')]
        private readonly HttpClientInterface $http,
        #[Autowire(service: 'patrimeter.carbure_trusted_http_client')]
        private readonly HttpClientInterface $trusted,
        #[Autowire('%env(CARBURE_ALLOWED_HOSTS)%')]
        string $allowedHosts,
    ) {
        $this->namedHosts = CarbureLink::allowedHosts($allowedHosts);
    }

    /**
     * Result of a Carbure MCP tool, decoded (Carbure sends it as JSON in a text content).
     *
     * @param array<string, int|string> $arguments
     *
     * @return array<mixed>
     *
     * @throws CarbureUnavailable
     */
    public function call(CarbureLink $link, string $tool, array $arguments = []): array
    {
        $named = in_array($link->host(), $this->namedHosts, true);
        if (!$named && self::isLocal($link->host())) {
            throw new CarbureUnavailable(CarbureUnavailable::HOST_NOT_ALLOWED);
        }
        $http = $named ? $this->trusted : $this->http;
        try {
            // Request to an address the user chose on purpose (their Carbure instance), hence the taint left aside:
            // $http refuses this machine and the link-local addresses even after name resolution (LOCAL_SUBNETS),
            // and only a host the administrator names in CARBURE_ALLOWED_HOSTS goes through $trusted.
            /** @psalm-suppress TaintedInput */
            $response = $http->request('POST', self::endpoint($link), [
                'timeout' => 5,
                'max_duration' => 10,
                'max_redirects' => 0,
                'headers' => [
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $link->token,
                    'MCP-Protocol-Version' => self::PROTOCOL_VERSION,
                ],
                'json' => ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]],
            ]);
            $status = $response->getStatusCode();
            if (in_array($status, [401, 403], true)) {
                throw new CarbureUnavailable(CarbureUnavailable::REFUSED);
            }
            if (in_array($status, [404, 405], true)) {
                throw new CarbureUnavailable(CarbureUnavailable::NOT_FOUND);
            }
            if ($status !== 200) {
                throw new CarbureUnavailable(CarbureUnavailable::UNREACHABLE);
            }
            $body = '';
            foreach ($http->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > self::MAX_BYTES) {
                    $response->cancel();

                    throw new CarbureUnavailable(CarbureUnavailable::INVALID);
                }
            }
        } catch (ExceptionInterface) {
            throw new CarbureUnavailable(CarbureUnavailable::UNREACHABLE);
        }

        return self::result($body);
    }

    /**
     * Host written as an address of this machine or a link-local one ("localhost", "127.0.0.1", "[::1]"…): refused
     * before any request, with a clear reason. A name that resolves to such an address is refused by the client.
     */
    private static function isLocal(string $host): bool
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }
        $address = trim($host, '[]');

        return filter_var($address, FILTER_VALIDATE_IP) !== false && IpUtils::checkIp($address, self::LOCAL_SUBNETS);
    }

    /**
     * Address of the MCP service: that of the instance, normalized again (a link saved before 2.25.2 may hold the
     * address of the service itself, …/api/mcp), followed by /api/mcp.
     */
    private static function endpoint(CarbureLink $link): string
    {
        return (CarbureLink::normalizeUrl($link->url) ?? $link->url) . '/api/mcp';
    }

    /**
     * Text content of the JSON-RPC result, decoded: { result: { content: [ { text: "<json>" } ], isError: false } }.
     *
     * @return array<mixed>
     *
     * @throws CarbureUnavailable
     */
    private static function result(string $body): array
    {
        $result = self::object(self::decode($body)['result'] ?? null);
        if (($result['isError'] ?? null) !== false) {
            throw new CarbureUnavailable(CarbureUnavailable::INVALID);
        }
        return self::decode(self::text(self::object(self::object($result['content'] ?? null)[0] ?? null)['text'] ?? null));
    }

    /**
     * @return array<mixed>
     *
     * @throws CarbureUnavailable
     */
    private static function decode(string $json): array
    {
        try {
            return self::object(json_decode($json, true, 32, JSON_THROW_ON_ERROR));
        } catch (\JsonException) {
            throw new CarbureUnavailable(CarbureUnavailable::INVALID);
        }
    }

    /** @throws CarbureUnavailable */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new CarbureUnavailable(CarbureUnavailable::INVALID);
    }

    /**
     * @return array<mixed>
     *
     * @throws CarbureUnavailable
     */
    private static function object(mixed $value): array
    {
        return is_array($value) ? $value : throw new CarbureUnavailable(CarbureUnavailable::INVALID);
    }
}
