<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The sign-in field accepts a login as well as an address, SMTP set or not: a type="email" field would make the
 * browser refuse "martin" before sending (regression of the 3.14.0 review; the test environment has SMTP set).
 */
final class LoginFieldTest extends FunctionalTestCase
{
    public function testAnAccountWithALoginSignsInWhenSmtpIsSet(): void
    {
        $crawler = $this->client->request('GET', '/connexion');
        self::assertSame('text', $crawler->filter('#email')->attr('type'));
        self::assertSame('username', $crawler->filter('#email')->attr('autocomplete'));
        self::assertSelectorTextContains('label[for="email"]', 'Identifiant ou adresse e-mail');

        $hash = self::service(PasswordHasherFactoryInterface::class)->getPasswordHasher(\Patrimeter\Security\User::class)->hash(self::PASSWORD);
        self::service(UserRepository::class)->create(UserId::fromString(Uuid::v7()->toRfc4122()), 'martin', $hash, '2026-11-01T00:00:00Z', '2026-11-01T00:00:00Z');
        $this->submitPassword('martin');
        self::assertResponseRedirects('/', Response::HTTP_SEE_OTHER);
    }
}
