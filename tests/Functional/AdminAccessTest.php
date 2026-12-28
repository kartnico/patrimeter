<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Security\Admin\AdminAccounts;
use Patrimeter\Security\Admin\AdminSessionSubscriber;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\RouteCatalog;
use Patrimeter\Tests\Support\TestAdmin;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

/**
 * Administration: reachable only by the admin account, signed in with its login, password and TOTP code together; a
 * code is never accepted twice; a user's session gives no access to it, and the admin's no access to any portfolio.
 */
final class AdminAccessTest extends FunctionalTestCase
{
    /** @var non-empty-string */
    private string $secret = 'A';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = TestAdmin::create(static::getContainer());
    }

    public function testDisplayPreferencesKeepTheCurrentAdminPage(): void
    {
        $login = $this->client->request('GET', '/admin/connexion');
        $this->client->submit($login->filter('.theme-toggle')->form());
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('html[data-theme="dark"]');

        $this->adminSignIn();
        $page = $this->client->request('GET', '/admin/reglages');
        $this->client->submit($page->filter('.locale-form button[value="en"]')->form());
        self::assertResponseRedirects('/admin/reglages', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('html[lang="en"][data-theme="dark"]');
        self::assertSelectorTextContains('h1', 'Settings');
    }

    public function testHomeFooterLinksToProtectedAdministration(): void
    {
        $page = $this->client->request('GET', '/connexion');
        $this->client->click($page->filter('footer')->selectLink('Administration')->link());
        self::assertResponseRedirects('/admin/connexion');

        $this->logIn();
        $page = $this->client->request('GET', '/');
        $this->client->click($page->filter('footer')->selectLink('Administration')->link());
        self::assertResponseRedirects('/admin/connexion');
    }

    public function testRecoveryInstructionsAreOnASeparatePublicPage(): void
    {
        $login = $this->client->request('GET', '/admin/connexion');
        self::assertStringNotContainsString('app:admin:reset', $login->filter('main')->text());
        $this->client->click($login->selectLink('Mot de passe du compte d\'administration oublié')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Mot de passe ou application perdus ?');
        self::assertSelectorTextContains('#admin-reset-linux', 'runuser -u www-data -- php /srv/patrimeter/bin/console app:admin:reset');
        self::assertSelectorTextContains('#admin-reset-docker', 'docker compose exec app patrimeter-console app:admin:reset');
    }

    public function testEveryAdminRouteRequiresTheAdmin(): void
    {
        $checked = $this->visitAdminRoutes('/admin/connexion');
        // A signed-in user gets no further.
        $this->logIn();
        $checked += $this->visitAdminRoutes('/admin/connexion');

        self::assertGreaterThanOrEqual(4, $checked);
    }

    public function testReplacingTheAdminInvalidatesPendingSignIn(): void
    {
        $this->submit('/admin/connexion', ['login' => TestAdmin::LOGIN, 'password' => TestAdmin::PASSWORD], '/admin/connexion');
        self::service(AdminAccounts::class)->reset();
        $secret = TestAdmin::create(static::getContainer());
        $this->submit('/admin/connexion/code', ['code' => TestUsers::totpCode(static::getContainer(), 0, $secret)], '/admin/connexion/code');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);
        $this->adminLogIn($secret);
        self::assertResponseRedirects('/admin', Response::HTTP_SEE_OTHER);
    }

    public function testTheAdminSignsInWithThePasswordThenACode(): void
    {
        $this->client->request('GET', '/admin/connexion');
        self::assertSelectorTextSame('.login-card button[type="submit"]', 'Se connecter');
        $this->submit('/admin/connexion', ['login' => TestAdmin::LOGIN, 'password' => TestAdmin::PASSWORD], '/admin/connexion');
        self::assertResponseRedirects('/admin/connexion/code', Response::HTTP_SEE_OTHER);
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER, 'not signed in before the code');

        $this->adminSignIn();
        self::assertResponseRedirects('/admin', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'État de l\'instance Patrimeter');

        $this->client->request('GET', '/admin/journal');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table.journal', 'Connexion');
        self::assertSelectorTextContains('table.journal', '127.0.0.1');
    }

    public function testAWrongPasswordOrCodeIsRefusedWithoutSayingWhich(): void
    {
        $this->adminSignIn(password: 'pas le bon mot de passe');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertSelectorTextContains('.flash-error', 'Identifiant ou mot de passe incorrect.');
        self::assertSelectorNotExists('input[name="code"]', 'the code is asked only after the password');

        $this->adminSignIn(code: '000000');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertSelectorTextContains('.flash-error', 'Code incorrect');
    }

    public function testACodeIsNeverAcceptedTwice(): void
    {
        $code = TestUsers::totpCode(static::getContainer(), 0, $this->secret);
        $this->adminSignIn(code: $code);
        self::assertResponseRedirects('/admin', Response::HTTP_SEE_OTHER);
        $this->submit('/admin/deconnexion', [], '/admin');

        $this->adminSignIn(code: $code);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testEachSignOutLeadsBackToItsOwnSignInPage(): void
    {
        $this->adminSignIn();
        $this->submit('/admin/deconnexion', [], '/admin');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);

        $this->logIn();
        $this->submit('/deconnexion', [], '/');
        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);
    }

    public function testTheStatusPageNamesTheVersionAndOnlyItMayAskGitHubForTheLatestOne(): void
    {
        $this->adminSignIn();
        $this->client->request('GET', '/admin');
        self::assertSelectorTextContains('.admin-facts', 'Version de Patrimeter');
        self::assertSelectorTextContains('.admin-facts', 'Archive sur Linux');
        self::assertSelectorExists('.admin-config a[href="/admin/reglages#setting-SMTP_HOST"]');
        self::assertSelectorExists('.admin-config a[href="/admin/reglages#setting-ADMIN_EMAIL"]');
        self::assertSelectorExists('[data-version-check="https://api.github.com/repos/kartzone-org/patrimeter/releases/latest"]');
        self::assertStringContainsString("connect-src 'self' https://api.github.com;", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));

        $this->client->request('GET', '/admin/journal');
        self::assertStringContainsString("connect-src 'self';", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }

    public function testStatusShowsEffectiveValuesAndTheirSourcesWithoutDisclosingSecrets(): void
    {
        $this->adminSignIn();
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_HOST' => 'mail.example.test', 'SMTP_PASSWORD' => 'private-mail-password']], '/admin/reglages');
        $page = $this->client->request('GET', '/admin');
        $rows = $page->filter('.admin-config tbody tr');
        self::assertSame(['SMTP_HOST', 'mail.example.test', 'Modifiée'], array_slice($rows->filterXPath('descendant-or-self::tr/th[normalize-space(.)="SMTP_HOST"]/..')->children()->each(static fn(\Symfony\Component\DomCrawler\Crawler $cell) => $cell->text()), 0, 3));
        self::assertSelectorTextContains('.admin-config .badge-modified', 'Modifiée');
        self::assertStringContainsString('Masquée', $rows->filterXPath('descendant-or-self::tr/th[normalize-space(.)="SMTP_PASSWORD"]/..')->text());
        self::assertStringNotContainsString('private-mail-password', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Système', $rows->filterXPath('descendant-or-self::tr/th[normalize-space(.)="DEFAULT_URI"]/..')->text());
        $this->submit('/admin/reglages/SMTP_HOST/environnement', [], '/admin/reglages');
        $page = $this->client->request('GET', '/admin');
        self::assertStringContainsString('Système', $page->filter('.admin-config tbody tr')->filterXPath('descendant-or-self::tr/th[normalize-space(.)="SMTP_HOST"]/..')->text());
    }

    public function testTheAdminReachesNoPortfolio(): void
    {
        $this->adminSignIn();
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/connexion');
        $this->client->request('GET', '/comptes');
        self::assertResponseRedirects('/connexion');
    }

    public function testTheCodePageNeedsTheRightPasswordFirst(): void
    {
        $this->client->request('GET', '/admin/connexion/code');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);
        $this->submit('/admin/connexion/code', ['code' => TestUsers::totpCode(static::getContainer(), 0, $this->secret)], '/admin/connexion');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);
    }

    public function testAnIdleAdminSessionExpires(): void
    {
        $this->adminSignIn();
        self::clock()->sleep(AdminSessionSubscriber::IDLE_TIMEOUT + 1);
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/connexion', Response::HTTP_SEE_OTHER);
    }

    private function adminSignIn(?string $password = null, ?string $code = null): void
    {
        $this->adminLogIn($this->secret, $password ?? TestAdmin::PASSWORD, $code);
    }

    private function visitAdminRoutes(string $expected): int
    {
        $checked = 0;
        foreach (RouteCatalog::routes(self::service(RouterInterface::class)) as $name => $route) {
            if (!in_array($name, RouteCatalog::ADMIN, true) || in_array($name, ['app_admin_login', 'app_admin_login_code', 'app_admin_recovery', 'app_admin_logout'], true)) {
                continue;
            }
            foreach ($route->getMethods() as $method) {
                $this->client->request($method, RouteCatalog::path($route, ['id' => '0190f3a0-0000-7000-8000-000000000001', 'name' => 'SMTP_HOST']), $method === 'POST' ? ['_csrf' => $this->csrfToken('/admin/connexion')] : []);
                self::assertResponseRedirects($expected, null, "$method {$route->getPath()} ($name)");
                ++$checked;
            }
        }

        return $checked;
    }
}
