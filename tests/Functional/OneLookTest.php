<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** One look for everybody since 4.0: the Thumb layout, the forest colour and the comfortable density, nothing to set. */
final class OneLookTest extends FunctionalTestCase
{
    public function testCookiesOfTheFormerChoicesChangeNothing(): void
    {
        $this->logIn();
        // Cookies of the former Appearance page and of the designs once on trial (4.0 recette).
        foreach (['patrimeter_accent' => 'ocean', 'patrimeter_density' => 'compact', 'patrimeter_design' => 'carnet'] as $name => $value) {
            $this->client->getCookieJar()->set(new Cookie($name, $value));
        }
        $crawler = $this->client->request('GET', '/saisie');

        self::assertResponseIsSuccessful();
        foreach (['data-accent', 'data-density', 'data-design'] as $attribute) {
            self::assertNull($crawler->filter('html')->attr($attribute), $attribute);
        }
        self::assertSame('#2f6f5e', $crawler->filter('meta[name="theme-color"]')->attr('content'));
        self::assertSelectorNotExists('form.design-switch');
    }

    public function testNoAppearancePageNorLinkToIt(): void
    {
        $this->logIn();
        $crawler = $this->client->request('GET', '/securite');

        self::assertSelectorNotExists('a[href="/apparence"]');
        self::assertSelectorNotExists('#appearance-title');
        // Behind "More" on a phone: the scenarios, the challenges, the accounts and the properties.
        self::assertSame(['/simulation', '/defis', '/comptes', '/biens'], $crawler->filter('nav.nav details.nav-more .nav-more-items a')->each(static fn($link): ?string => $link->attr('href')));

        $this->client->request('GET', '/apparence');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
