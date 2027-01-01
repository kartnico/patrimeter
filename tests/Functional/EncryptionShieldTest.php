<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** The shield of the top bar: the reminder that the data is encrypted, and how (docs/encryption.md). */
final class EncryptionShieldTest extends FunctionalTestCase
{
    public function testEverySignedInPageCarriesTheShieldAndHowTheDataIsEncrypted(): void
    {
        $this->logIn();
        $shield = $this->client->request('GET', '/')->filter('.topbar details.shield-menu');

        self::assertCount(1, $shield);
        self::assertSame('Vos données sont chiffrées', $shield->filter('summary')->attr('title'));
        self::assertSame(['Votre clé', 'Le chiffrement', 'Sur le serveur', 'Clés perdues'], self::facts($shield), 'over HTTP, no word on the connection');
        self::assertStringContainsString('XChaCha20-Poly1305', $shield->text());
    }

    public function testHttpsIsNamedOnlyWhenTheConnectionUsesIt(): void
    {
        $this->logIn();
        $shield = $this->client->request('GET', '/', server: ['HTTPS' => 'on'])->filter('.shield-menu');

        self::assertSame('Connexion au serveur', self::facts($shield)[4] ?? null);
    }

    public function testADemonstrationAccountIsToldItsKeyLivesInTheSessionOnly(): void
    {
        $this->submit('/demo', [], '/connexion');
        $this->client->followRedirect();
        $shield = $this->client->request('GET', '/')->filter('.shield-menu');

        self::assertSame(['Compte de démonstration', 'Votre clé', 'Le chiffrement', 'Sur le serveur', 'Clés perdues'], self::facts($shield));
    }

    /** On the sign-in page, in words at the foot of the form; nowhere else before signing in. */
    public function testTheSignInPageSaysItInWords(): void
    {
        $shield = $this->client->request('GET', '/connexion')->filter('.login-card .shield-menu');
        self::assertCount(1, $shield);
        self::assertSame('Vos données sont chiffrées', $shield->filter('summary')->text());
        self::assertCount(1, $shield->filter('summary .icon'));
        self::assertSame(['Votre clé', 'Le chiffrement', 'Sur le serveur', 'Clés perdues'], self::facts($shield));
        self::assertCount(0, $this->client->request('GET', '/inscription')->filter('.shield-menu'));
    }

    /** @return list<string> */
    private static function facts(Crawler $shield): array
    {
        return $shield->filter('.shield-facts dt')->each(static fn(Crawler $term): string => $term->text());
    }
}
