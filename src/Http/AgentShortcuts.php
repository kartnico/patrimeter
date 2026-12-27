<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Patrimeter\Security\Api\ApiResource;

/**
 * Links that add the MCP service of this instance to an AI agent. Claude, VS Code and Cursor document one that fills the address
 * in; ChatGPT and Vibe do not (December 2026): theirs opens the page where the user pastes it. The agent shows what it is about to
 * add and asks for a confirmation, then Patrimeter asks for the user's agreement (OAuth): these links hold the address of the
 * instance, nothing secret.
 */
final class AgentShortcuts
{
    /** Endings of the addresses of a local network, which lead nowhere from the Internet. */
    private const string LOCAL_HOST = '/(?:^|\.)(?:localhost|local|lan|home|internal|intranet|arpa|test)$/i';

    public function __construct(private readonly ApiResource $resource) {}

    /**
     * Whether an agent that connects from its publisher's servers (Claude, ChatGPT, Vibe) can reach this instance: HTTPS, and not an
     * address of a local network. Those that run on the user's computer (VS Code, Cursor, Lumo, Codex) do without.
     */
    public function isPublic(): bool
    {
        $address = parse_url($this->resource->mcp());
        $host = trim($address['host'] ?? '', '[]');
        if (($address['scheme'] ?? '') !== 'https') {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
        }

        return str_contains($host, '.') && preg_match(self::LOCAL_HOST, $host) !== 1;
    }

    /** Claude, on its site and in its applications: https://claude.com/docs/connectors/building/directory-vs-custom. */
    public function claude(): string
    {
        return 'https://claude.ai/customize/connectors?' . self::query(['modal' => 'add-custom-connector', 'connectorName' => 'Patrimeter', 'connectorUrl' => $this->resource->mcp()]);
    }

    /** ChatGPT, page of its plugins: https://developers.openai.com/plugins/deploy/connect-chatgpt. */
    public function chatGpt(): string
    {
        return 'https://chatgpt.com/plugins';
    }

    /** Vibe (Mistral, formerly Le Chat), page of its connectors: https://docs.mistral.ai/vibe/work/web/connectors/mcp-connectors. */
    public function vibe(): string
    {
        return 'https://chat.mistral.ai/connections';
    }

    /** VS Code, for GitHub Copilot: https://code.visualstudio.com/api/extension-guides/ai/mcp. */
    public function vsCode(): string
    {
        return 'vscode:mcp/install?' . rawurlencode(self::json(['name' => 'patrimeter', 'type' => 'http', 'url' => $this->resource->mcp()]));
    }

    /** Cursor: https://cursor.com/docs/mcp/install-links. */
    public function cursor(): string
    {
        return 'cursor://anysphere.cursor-deeplink/mcp/install?' . self::query(['name' => 'patrimeter', 'config' => base64_encode(self::json(['url' => $this->resource->mcp()]))]);
    }

    /** @param array<string, string> $parameters */
    private static function query(array $parameters): string
    {
        return http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string, string> $configuration */
    private static function json(array $configuration): string
    {
        return json_encode($configuration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
