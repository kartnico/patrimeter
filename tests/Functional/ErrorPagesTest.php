<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/** Error pages as in production: generic, in French, without technical details. */
final class ErrorPagesTest extends FunctionalTestCase
{
    #[\Override]
    protected static function clientOptions(): array
    {
        return ['debug' => false];
    }

    public function testUnknownPage(): void
    {
        $this->logIn();
        $this->client->request('GET', '/inexistant');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSelectorTextSame('h1', 'Page introuvable');
        self::assertSelectorTextContains('main p', 'L\'adresse est inexacte');
        self::assertSelectorTextContains('.error-page', 'Erreur 404');
        self::assertStringNotContainsString('Symfony', $this->body());
    }

    public function testUnknownAccount(): void
    {
        $this->logIn();
        $this->client->request('GET', '/comptes/424242');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertStringNotContainsString('Compte introuvable', $this->body(), 'le message interne n\'est pas affiché');
    }

    public function testMethodNotAllowed(): void
    {
        $this->logIn();
        $this->client->request('GET', '/comptes/1/supprimer');

        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        self::assertSelectorTextSame('h1', 'Cette adresse ne s\'ouvre pas seule');
        self::assertSelectorTextContains('main p', 'Reprenez depuis la page qui le contient.');
    }

    public function testInvalidCsrfTokenOnAnActionWithoutFormPage(): void
    {
        $this->logIn();
        $this->client->request('POST', '/comptes/1/supprimer', ['_csrf' => 'invalide']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSelectorTextContains('main p', 'Le formulaire a expiré ou est invalide.');
    }

    public function testErrorPageForAnonymousVisitorHasNoNavigation(): void
    {
        $this->client->request('GET', '/inexistant');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSelectorNotExists('nav.nav');
        self::assertSelectorTextSame('.error-page a.btn-primary[href="/"]', 'Aller à l\'accueil', 'nobody is recognised yet');
    }

    public function testAnErrorOfTheServerIsNotTheFaultOfThePerson(): void
    {
        $this->client->request('GET', '/connexion');
        static::getContainer()->get('request_stack')->push($this->client->getRequest());
        $page = new Crawler(static::getContainer()->get('twig')->render('@Twig/Exception/error.html.twig', ['status_code' => 500]));

        self::assertSame('Une erreur est survenue', $page->filter('h1')->text());
        self::assertStringContainsString('Ce n\'est pas de votre fait.', $page->filter('.error-page')->text());
    }
}
