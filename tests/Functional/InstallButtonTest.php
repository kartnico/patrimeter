<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Tests\Support\FunctionalTestCase;

/** Installation as an application, offered on the sign-in page (assets/js/install.js, tests/js/install.test.mjs). */
final class InstallButtonTest extends FunctionalTestCase
{
    /** Hidden until the script runs, with the steps of every browser the script can name. */
    public function testTheSignInPageHoldsTheButtonAndTheStepsOfEveryBrowser(): void
    {
        $box = $this->client->request('GET', '/connexion')->filter('[data-install][hidden]');
        self::assertSame("Installer l'application", trim($box->filter('[data-install-button]')->text()));

        $script = (string) file_get_contents(__DIR__ . '/../../assets/js/install.js');
        preg_match_all("/(?:return|\\?|:) '([a-z]+)'/", $script, $matches);
        $named = array_values(array_unique($matches[1]));
        self::assertCount(6, $named);
        self::assertEqualsCanonicalizing($named, $box->filter('template')->extract(['data-install-for']));
    }

    public function testEveryPageNamesTheManifestAndTheIconOfTheApplication(): void
    {
        $crawler = $this->client->request('GET', '/connexion');
        self::assertMatchesRegularExpression('~^/assets/pwa/manifest-[^/]+\.json$~', (string) $crawler->filter('link[rel="manifest"]')->attr('href'));
        self::assertMatchesRegularExpression('~^/assets/pwa/apple-touch-icon-[^/]+\.png$~', (string) $crawler->filter('link[rel="apple-touch-icon"]')->attr('href'));
    }
}
