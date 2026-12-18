<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * The service a request is meant for: the REST API, the MCP service, or what they share (OAuth server, personal tokens,
 * AI agents tab). Every check of these services asks this enum: availability, origin of the MCP requests, rate limit,
 * audience of the token, format of the errors. A request is thus never routed to one service and checked as another.
 *
 * After the router, the route it resolved decides. Before it, the path decides, decoded exactly as the router and the
 * firewalls decode it (rawurldecode): "/%6Dcp" is "/mcp" for all of them. RouteServiceTest checks that both give the
 * same answer for every route of the application.
 */
enum ApiService
{
    case Api;
    case Mcp;
    case Shared;

    /** Reference of the REST API and its OpenAPI descriptions (ApiReferenceController), pages of the API service. */
    public const string REFERENCE_PATH = '/securite/agents-ia/reference-api';

    /** Prefix of the route of the MCP bundle's endpoint (_mcp_endpoint_<server>). */
    public const string MCP_ROUTE_PREFIX = '_mcp_endpoint_';

    /** Service of the request: its route once routed, its decoded path before that; null for an ordinary page. */
    public static function of(Request $request): ?self
    {
        $route = self::route($request);

        return $route === null ? self::ofPath($request->getPathInfo()) : self::ofRoute($route);
    }

    /**
     * Endpoint behind a bearer token that the request was routed to: a route of the API or the MCP endpoint. Null for
     * anything else, their metadata and the OAuth server included, and for a request not routed yet.
     */
    public static function endpointOf(Request $request): ?self
    {
        $route = self::route($request);

        return match (true) {
            $route === null => null,
            str_starts_with($route, 'app_api_') => self::Api,
            str_starts_with($route, self::MCP_ROUTE_PREFIX) => self::Mcp,
            default => null,
        };
    }

    public static function ofRoute(string $route): ?self
    {
        return match (true) {
            str_starts_with($route, 'app_api_'), $route === 'app_oauth_resource_metadata_api', str_starts_with($route, 'app_security_api_') => self::Api,
            str_starts_with($route, self::MCP_ROUTE_PREFIX), $route === 'app_oauth_resource_metadata_mcp' => self::Mcp,
            str_starts_with($route, 'app_oauth_'), str_starts_with($route, 'app_access_token_'), $route === 'app_security_agents' => self::Shared,
            default => null,
        };
    }

    /** Route resolved by the router, null before it. */
    private static function route(Request $request): ?string
    {
        return $request->attributes->has('_route') ? $request->attributes->getString('_route') : null;
    }

    /** @param string $path raw path of the request (Request::getPathInfo()), decoded here like the router does */
    public static function ofPath(string $path): ?self
    {
        $path = rawurldecode($path);

        return match (true) {
            str_starts_with($path, '/api/'), $path === '/.well-known/oauth-protected-resource/api',
            $path === self::REFERENCE_PATH, str_starts_with($path, self::REFERENCE_PATH . '/') => self::Api,
            $path === '/mcp', $path === '/.well-known/oauth-protected-resource/mcp' => self::Mcp,
            $path === '/.well-known/oauth-protected-resource', $path === '/.well-known/oauth-authorization-server',
            str_starts_with($path, '/oauth/'), $path === '/securite/jetons', str_starts_with($path, '/securite/jetons/'),
            $path === '/securite/agents-ia' => self::Shared,
            default => null,
        };
    }
}
