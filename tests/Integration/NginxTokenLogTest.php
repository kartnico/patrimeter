<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * No single-use token in nginx's access log: the "patrimeter" log format masks the token of every route that carries
 * one in its address (activation, password reset, registration confirmation, unsubscription), in the address and in
 * the referrer (regression of the 3.14.0 review; checked on a real nginx by the deployment job).
 */
final class NginxTokenLogTest extends KernelTestCase
{
    private const string LIMITS = __DIR__ . '/../../docs/nginx/patrimeter-limits.conf';
    private const string APP = __DIR__ . '/../../docs/nginx/patrimeter-app.conf';
    private const string TOKEN = 'AAAAAAAAAAAAAAAAAAAAAA.BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB';

    public function testEveryTokenInAnAddressIsMasked(): void
    {
        $config = (string) file_get_contents(self::LIMITS);
        self::assertSame(1, preg_match('/map \$request_uri \$patrimeter_logged_uri \{\s*"~([^"]+)"/', $config, $uri));
        self::assertSame(1, preg_match('/map \$http_referer \$patrimeter_logged_referer \{\s*"~([^"]+)"/', $config, $referer));
        self::assertStringContainsString('access_log /var/log/nginx/patrimeter.example.org.access.log patrimeter;', (string) file_get_contents(self::APP));

        $checked = 0;
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_contains($route->getPath(), '{token}')) {
                continue;
            }
            $path = str_replace('{token}', self::TOKEN, $route->getPath());
            self::assertSame(1, preg_match("\x01" . $uri[1] . "\x01", $path), "$name : jeton non masqué dans l'adresse");
            self::assertSame(1, preg_match("\x01" . $referer[1] . "\x01", 'https://patrimeter.example' . $path), "$name : jeton non masqué dans le référent");
            ++$checked;
        }
        self::assertGreaterThanOrEqual(8, $checked);
        self::assertSame(0, preg_match("\x01" . $uri[1] . "\x01", '/mot-de-passe-oublie/envoye'), 'pages without a token stay in the log as they are');
    }
}
