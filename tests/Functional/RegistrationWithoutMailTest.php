<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Application\Settings\InstanceSettings;
use Patrimeter\Infrastructure\Mail\MailDelivery;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Instance without SMTP: an account is created with a login instead of an email address, ready at once (no link could
 * be sent), signs in with it; the forgotten password page says to ask the administrator for a link.
 */
final class RegistrationWithoutMailTest extends FunctionalTestCase
{
    private const string NEW_PASSWORD = 'une phrase de passe solide';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        self::getContainer()->set(MailDelivery::class, new MailDelivery(null, self::service(InstanceSettings::class)));
    }

    public function testAnAccountIsCreatedWithALoginAndSignsInWithIt(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        self::assertSelectorTextContains('label[for="email"]', 'Identifiant');
        self::assertStringNotContainsString('lien de confirmation par e-mail', $crawler->filter('main')->text());
        self::assertSelectorTextContains('main', 'À votre première connexion');
        self::assertSame('text', $crawler->filter('#email')->attr('type'));
        self::assertSelectorTextContains('#login-hint', 'n\'envoie pas d\'e-mails');

        $this->submit('/inscription', ['email' => 'a', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD], '/inscription');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-email', 'Identifiant invalide');

        $this->submit('/inscription', ['email' => 'Camille.Martin', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD], '/inscription');
        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);
        $user = self::service(UserRepository::class)->findByEmail('camille.martin');
        self::assertNotNull($user);
        self::assertTrue($user['email_verified'], 'ready at once: no link to confirm');
        self::assertEmailCount(0);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Compte « camille.martin » créé', $this->flashes());
        self::assertSelectorTextContains('label[for="email"]', 'Identifiant ou adresse e-mail');
        self::assertCount(1, $crawler->filter('a[href="/mot-de-passe-oublie"]'));

        // The same login again: taken.
        $this->submit('/inscription', ['email' => 'camille.martin', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD], '/inscription');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-email', 'déjà pris');

        // Signs in with the login: the second factor is asked for next.
        $this->submitPassword('Camille.Martin', self::NEW_PASSWORD);
        self::assertResponseRedirects('/', Response::HTTP_SEE_OTHER);
    }

    /**
     * Registration limited to some domains: without email, nobody can prove an address, so a login-based registration
     * would let anyone in. It stays closed instead (regression: SMTP paused turned a domain restriction into an open
     * registration).
     */
    public function testARestrictionToSomeDomainsKeepsRegistrationClosedWithoutEmail(): void
    {
        self::assertNull(self::service(InstanceSettings::class)->save('REGISTRATION_ALLOWED_DOMAINS', 'example.test'));

        $crawler = $this->client->request('GET', '/inscription');
        self::assertCount(0, $crawler->filter('form[action="/inscription"]'), 'no form offered');
        $this->submit('/inscription', ['email' => 'mallory', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD], '/connexion');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertNull(self::service(UserRepository::class)->findByEmail('mallory'));
        $crawler = $this->client->request('GET', '/connexion');
        self::assertCount(0, $crawler->filter('a[href="/inscription"]'), 'no registration link on the sign-in page');
    }

    public function testTheForgottenPasswordPageSendsToTheAdministrator(): void
    {
        $this->client->request('GET', '/mot-de-passe-oublie');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Demandez à son administrateur');
        self::assertSelectorNotExists('form[action="/mot-de-passe-oublie"]');
    }
}
