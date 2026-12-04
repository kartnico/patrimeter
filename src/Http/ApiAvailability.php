<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * REST API and MCP service, each enabled by an environment variable (API_ENABLED, MCP_ENABLED), disabled by default:
 * an instance exposes nothing more than its pages until the administrator decides so. The OAuth authorization server,
 * the personal tokens and the AI agents tab of My account only exist if one of the two is enabled.
 */
final class ApiAvailability
{
    public function __construct(
        #[Autowire('%env(bool:setting:API_ENABLED)%')]
        public readonly bool $api,
        #[Autowire('%env(bool:setting:MCP_ENABLED)%')]
        public readonly bool $mcp,
    ) {}

    public function any(): bool
    {
        return $this->api || $this->mcp;
    }

    /** True if the service is served on this instance: an ordinary page (null) always, a service if it is enabled. */
    public function allows(?ApiService $service): bool
    {
        return match ($service) {
            ApiService::Api => $this->api,
            ApiService::Mcp => $this->mcp,
            ApiService::Shared => $this->any(),
            null => true,
        };
    }
}
