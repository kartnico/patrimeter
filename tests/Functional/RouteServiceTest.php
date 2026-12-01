<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Http\ApiService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;

/**
 * One classification of the API and MCP requests (ApiService): the checks made before the router (availability) read
 * the path, those made after it read the route. For every route of the application, both must give the same service,
 * whatever the encoding of the address: otherwise a request could be routed to one service and checked as another.
 */
final class RouteServiceTest extends KernelTestCase
{
    public function testThePathAndTheRouteGiveTheSameService(): void
    {
        self::bootKernel();
        $differences = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            $path = (string) preg_replace('/\{[^}]+\}/', 'x', $route->getPath());
            $byRoute = ApiService::ofRoute($name);
            foreach ([$path, self::encoded($path)] as $address) {
                if (ApiService::ofPath($address) !== $byRoute) {
                    $differences[] = "$name: $address";
                }
            }
        }

        self::assertSame([], $differences);
    }

    /** Only the routes of the API and the MCP endpoint take a bearer token; their metadata and OAuth server take none. */
    public function testTheTokenEndpointsAreTheRoutesOfTheApiFirewall(): void
    {
        self::bootKernel();
        $differences = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            $request = Request::create($route->getPath());
            $request->attributes->set('_route', $name);
            $behindToken = preg_match('{^/(api/|mcp$)}', $route->getPath()) === 1;
            if ($behindToken !== (ApiService::endpointOf($request) !== null)) {
                $differences[] = $name;
            }
        }

        self::assertSame([], $differences);
    }

    /** Every character but the slashes, percent-encoded. */
    private static function encoded(string $path): string
    {
        return implode('/', array_map(static fn(string $segment): string => implode('', array_map(
            static fn(string $character): string => '%' . strtoupper(bin2hex($character)),
            str_split($segment),
        )), explode('/', $path)));
    }
}
