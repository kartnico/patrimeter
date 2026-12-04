<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Doctrine\DBAL\Connection;
use Patrimeter\Security\Admin\AdminAccounts;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestAdmin;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;

/**
 * Installation wizard: the admin account is created with the setup code printed on the server, then its authenticator
 * app; afterwards the wizard no longer exists. A new instance (no user, no admin) is led to it from the sign-in page.
 */
final class SetupTest extends FunctionalTestCase
{
    private const string ADMIN_PASSWORD = 'une phrase de passe solide';

    public function testANewInstanceIsLedToTheWizardThatChecksItsConfiguration(): void
    {
        self::service(Connection::class)->executeStatement('DELETE FROM users');
        $this->client->request('GET', '/connexion');
        self::assertResponseRedirects('/installation');

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Installation');
        $checks = $crawler->filter('ul[aria-labelledby="setup-checks-title"] li');
        self::assertCount(1, $checks);
        self::assertStringContainsString('Connexion chiffrée (HTTPS) (à corriger)', $checks->eq(0)->text());
        self::assertCount(1, $crawler->filter('form[action="/installation"] input[name="code"]'));
    }

    public function testAnInstanceWithUsersButNoAdminKeepsItsSignInPage(): void
    {
        $this->client->request('GET', '/connexion');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/installation');
        self::assertResponseIsSuccessful('the wizard waits for the setup code');
    }

    public function testWithoutTheSetupCodeNothingIsCreated(): void
    {
        $accounts = self::service(AdminAccounts::class);
        $accounts->issueSetupCode();
        $this->submit('/installation', ['code' => 'AAAA-BBBB-CCCC-DDDD', 'login' => 'admin', 'password' => self::ADMIN_PASSWORD, 'password_confirmation' => self::ADMIN_PASSWORD], '/installation');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-code', 'Code d\'installation incorrect');
        self::assertCount(1, $this->client->getCrawler()->filter('#setup-checks-title + ul li'));
        self::assertNull($accounts->login());
    }

    public function testAnExpiredCodeIsRefused(): void
    {
        $code = (string) self::service(AdminAccounts::class)->issueSetupCode();
        self::clock()->sleep(AdminAccounts::SETUP_CODE_LIFETIME + 1);

        self::assertFalse(self::service(AdminAccounts::class)->isSetupCodeValid($code));
    }

    public function testTheAdminIsCreatedWithItsAuthenticatorAppThenTheWizardIsGone(): void
    {
        $accounts = self::service(AdminAccounts::class);
        $code = (string) $accounts->issueSetupCode();
        $this->submit('/installation', ['code' => strtolower(str_replace('-', ' ', $code)), 'login' => 'Admin', 'password' => self::ADMIN_PASSWORD, 'password_confirmation' => self::ADMIN_PASSWORD], '/installation');
        self::assertResponseRedirects('/installation/application', Response::HTTP_SEE_OTHER);
        self::assertFalse($accounts->exists(), 'not usable before its TOTP');

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('#setup-checks-title + ul', 'ADMIN_EMAIL');
        self::assertSelectorTextContains('h1', 'Protégez le compte d\'administration');
        $secret = str_replace(' ', '', $crawler->filter('.secret-key code')->text());
        self::assertNotSame('', $secret);
        $this->submit('/installation/application', ['code' => '000000'], '/installation/application');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->submit('/installation/application', ['code' => TestUsers::totpCode(static::getContainer(), 0, $secret)], '/installation/application');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);
        self::assertTrue($accounts->exists());
        self::assertSame('admin', $accounts->login(), 'login in lower case');
        self::assertFalse($accounts->isSetupCodeValid($code), 'the setup code is spent');

        $this->client->request('GET', '/installation');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertNull($accounts->issueSetupCode(), 'no new code once an admin exists');
    }

    public function testANewerCodeEndsTheSetupStartedWithTheOldOne(): void
    {
        $secret = $this->startSetup();
        $csrf = $this->csrfToken('/installation/application');
        self::service(AdminAccounts::class)->issueSetupCode();

        $this->client->request('GET', '/installation/application');
        self::assertResponseRedirects('/installation', Response::HTTP_SEE_OTHER);
        $this->client->request('POST', '/installation/application', ['_csrf' => $csrf, 'code' => TestUsers::totpCode(static::getContainer(), 0, $secret)]);
        self::assertResponseRedirects('/installation', Response::HTTP_SEE_OTHER);
        self::assertFalse(self::service(AdminAccounts::class)->exists());
    }

    public function testACodeExpiredDuringTheSetupEndsIt(): void
    {
        $accounts = self::service(AdminAccounts::class);
        $uuid = (string) $accounts->startSetup('admin', self::ADMIN_PASSWORD, (string) $accounts->issueSetupCode());
        $secret = (string) $accounts->pendingSecret($uuid);
        self::assertNotSame('', $secret);
        // The browser's session would have expired too: the account itself refuses a confirmation after 24 hours.
        self::clock()->sleep(AdminAccounts::SETUP_CODE_LIFETIME + 1);

        self::assertFalse($accounts->isPendingSetupCurrent($uuid));
        self::assertFalse($accounts->confirmSetup($uuid, TestUsers::totpCode(static::getContainer(), 0, $secret)));
        self::assertFalse($accounts->exists());
    }

    /** @return non-empty-string the TOTP secret shown at step 2 */
    private function startSetup(): string
    {
        $code = (string) self::service(AdminAccounts::class)->issueSetupCode();
        $this->submit('/installation', ['code' => $code, 'login' => 'admin', 'password' => self::ADMIN_PASSWORD, 'password_confirmation' => self::ADMIN_PASSWORD], '/installation');
        self::assertResponseRedirects('/installation/application', Response::HTTP_SEE_OTHER);
        $secret = str_replace(' ', '', $this->client->followRedirect()->filter('.secret-key code')->text());

        return $secret !== '' ? $secret : throw new \LogicException('Clé TOTP absente.');
    }

    public function testTheSecondStepNeedsTheBrowserThatPassedTheCode(): void
    {
        $this->client->request('GET', '/installation/application');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testAnAdminMakesTheWizardDisappear(): void
    {
        TestAdmin::create(static::getContainer());
        $this->client->request('GET', '/installation');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
