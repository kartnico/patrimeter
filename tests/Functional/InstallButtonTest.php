<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Tests\Support\FunctionalTestCase;

/** Installation as an application, offered in the top bar (assets/js/install.js, tests/js/install.test.mjs). */
final class InstallButtonTest extends FunctionalTestCase
{
    /** Hidden until the script runs, with the steps of every browser the script can name. */
    public function testTheTopBarHoldsTheButtonAndTheStepsOfEveryBrowser(): void
    {
        $menu = $this->client->request('GET', '/connexion')->filter('.topbar details[data-install][hidden]:not([data-install-quiet])');
        self::assertSame("Installer l'application", $menu->filter('summary')->attr('title'));
        self::assertSame('Installer', $menu->filter('[data-install-button][hidden]')->text());

        $script = (string) file_get_contents(__DIR__ . '/../../assets/js/install.js');
        preg_match_all("/(?:return|\\?|:) '([a-z]+)'/", $script, $matches);
        $named = array_values(array_unique($matches[1]));
        self::assertCount(7, $named);
        self::assertEqualsCanonicalizing($named, $menu->filter('template')->extract(['data-install-for']));
    }

    /** Once signed in, quiet: no icon where there is nothing to install. Not on the pages before the account is ready. */
    public function testTheButtonStaysWithinReachOnceSignedIn(): void
    {
        self::assertCount(0, $this->client->request('GET', '/inscription')->filter('[data-install]'));
        $this->logIn();
        self::assertCount(1, $this->client->followRedirect()->filter('.topbar details[data-install][data-install-quiet][hidden]'));
    }

    public function testEveryPageNamesTheManifestAndTheIconOfTheApplication(): void
    {
        $crawler = $this->client->request('GET', '/connexion');
        self::assertMatchesRegularExpression('~^/assets/pwa/manifest-[^/]+\.json$~', (string) $crawler->filter('link[rel="manifest"]')->attr('href'));
        self::assertMatchesRegularExpression('~^/assets/pwa/apple-touch-icon-[^/]+\.png$~', (string) $crawler->filter('link[rel="apple-touch-icon"]')->attr('href'));
    }
}
