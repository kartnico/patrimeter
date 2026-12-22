<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Infrastructure\Persistence\UserRepository;
use Patrimeter\Security\Admin\AdminJournal;
use Patrimeter\Security\Vault\RecoveryKey;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestAdmin;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users managed by the administrator: creation with an activation link (the user chooses the password, then the TOTP
 * at the first sign-in), link for a lost password, suspension, TOTP reset and immediate deletion (identifier and admin
 * code asked).
 */
final class AdminUsersTest extends FunctionalTestCase
{
    /** @var non-empty-string */
    private string $secret = 'A';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = TestAdmin::create(static::getContainer());
        $this->adminLogIn($this->secret);
        self::assertResponseRedirects('/admin', Response::HTTP_SEE_OTHER);
        $this->unlock();
    }

    public function testThePageIsReadOnlyUntilACodeUnlocksTheActions(): void
    {
        $this->submit('/admin/utilisateurs/verrouiller', [], '/admin/utilisateurs');
        $crawler = $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorTextContains('.admin-lock', 'Lecture seule');
        self::assertSelectorTextContains('.admin-user-actions a[href="#unlock-code"]', 'Déverrouiller les actions');
        $headers = $crawler->filter('.admin-users thead [data-heading]')->extract(['_text']);
        self::assertSame(array_slice($headers, 1), $crawler->filter('.admin-users tbody tr')->first()->filter('.account-column-label')->extract(['_text']), 'each mobile value keeps its desktop heading');
        self::assertCount(0, $crawler->filter('form[action="/admin/utilisateurs"]'), 'no creation form while locked');
        $this->submit('/admin/utilisateurs', ['identifier' => 'refuse@example.test'], '/admin/utilisateurs');
        self::assertNull(self::service(UserRepository::class)->findByEmail('refuse@example.test'));

        $this->submit('/admin/utilisateurs/deverrouiller', ['code' => '000000'], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Code incorrect');

        $this->unlock();
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorTextContains('.admin-lock', 'Actions déverrouillées');
        $cell = $this->client->getCrawler()->filter('.admin-users tbody tr td:last-child')->first();
        $target = $cell->filter('button.admin-actions-toggle')->attr('popovertarget');
        self::assertNotEmpty($target);
        self::assertCount(1, $cell->filter('ul[popover][id="' . $target . '"]'));
        self::assertGreaterThan(0, $cell->filter('ul[popover] li form')->count());
        self::assertSame($target, $cell->filter('.admin-popover button[popovertargetaction="hide"]')->attr('popovertarget'), 'cancelling closes the entire popover stack');
        self::clock()->sleep(\Patrimeter\Controller\Admin\AdminUserController::UNLOCK_LIFETIME + 1);
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorTextContains('.admin-lock', 'Lecture seule');
    }

    public function testRepeatedUnlockFailuresKeepActionsLockedEvenWithTheRightCode(): void
    {
        $this->submit('/admin/utilisateurs/verrouiller', [], '/admin/utilisateurs');
        for ($i = 0; $i < 5; ++$i) {
            $this->submit('/admin/utilisateurs/deverrouiller', ['code' => 'invalid'], '/admin/utilisateurs');
        }
        self::clock()->sleep(30);
        $this->submit('/admin/utilisateurs/deverrouiller', ['code' => $this->code()], '/admin/utilisateurs');
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.admin-lock', 'Lecture seule');
        self::assertSelectorNotExists('.admin-user-actions [popovertarget]');
    }

    public function testNewUserExplainsManualActivationWhenSmtpIsDisabled(): void
    {
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorTextContains('#identifier-hint', 'adresse e-mail');
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_ENABLED' => '0']], '/admin/reglages');
        $page = $this->client->request('GET', '/admin/utilisateurs');
        self::assertSelectorTextContains('label[for="identifier"]', 'Identifiant');
        self::assertStringNotContainsString('e-mail', $page->filter('section[aria-labelledby="admin-user-new"]')->text());
        $this->submit('/admin/utilisateurs', ['identifier' => 'invite-local'], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Transmettez ce lien');
        self::assertSelectorTextContains('.badge-pending', 'à activer');
        self::assertEmailCount(0);
    }

    public function testACreatedUserActivatesTheAccountWithTheLink(): void
    {
        $this->submit('/admin/utilisateurs', ['identifier' => 'Nouvelle@Example.test'], '/admin/utilisateurs');
        self::assertResponseRedirects('/admin/utilisateurs', Response::HTTP_SEE_OTHER);
        self::assertEmailCount(1);
        $crawler = $this->client->followRedirect();
        $message = $crawler->filter('.flash-success')->text();
        self::assertSame(1, preg_match('#http://localhost(/activation/\S+)#', $message, $link), $message);
        $user = self::service(UserRepository::class)->findByEmail('nouvelle@example.test');
        self::assertNotNull($user);
        self::assertNull($user['password_hash']);

        // The user, in another browser.
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $link[1]);
        self::assertSelectorTextContains('h1', 'Activer votre compte');
        $this->submit($link[1], ['password' => 'un mot de passe tout neuf', 'password_confirmation' => 'un mot de passe tout neuf'], $link[1]);
        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);
        $this->client->request('GET', $link[1]);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, 'single use');

        $this->submitPassword('nouvelle@example.test', 'un mot de passe tout neuf');
        self::assertResponseRedirects('/', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertResponseRedirects('/securite/application');
    }

    /** Server without SMTP: the link handed over by the administrator is the only way to use the recovery key. */
    public function testAUserWhoLostThePasswordKeepsTheirDataWithTheLinkOfTheAdministrator(): void
    {
        $user = TestUsers::create(static::getContainer(), 'nico');
        self::createAccount('Livret-Secret-5e2c', 'livret_a', '2025-01-01', $user);
        $this->submit('/admin/reglages', ['group' => 'mail', 'settings' => ['SMTP_ENABLED' => '0']], '/admin/reglages');

        $first = $this->passwordLink($user->value);
        $link = $this->passwordLink($user->value);
        self::assertEmailCount(0);
        self::assertSame(['label' => 'Lien de nouveau mot de passe', 'target' => 'nico'], array_intersect_key(self::service(AdminJournal::class)->latest()[0], ['label' => 1, 'target' => 1]));
        $this->client->request('GET', '/admin/utilisateurs');
        self::assertStringNotContainsString($link, $this->body(), 'shown once');

        // The user, in another browser, almost a day later.
        $this->client->getCookieJar()->clear();
        self::clock()->sleep(86_400 - 60);
        $this->client->request('GET', $first);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, 'replaced by the second link');
        $this->client->request('GET', $link);
        self::assertSelectorTextContains('h1', 'Nouveau mot de passe');
        $password = 'un mot de passe tout neuf';
        $this->submit($link, ['password' => $password, 'password_confirmation' => $password, 'recovery_key' => RecoveryKey::format(TestUsers::RECOVERY_KEY), 'code' => TestUsers::totpCode(static::getContainer())], $link);
        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);

        self::clock()->sleep(60);
        $this->logIn('nico', $password);
        $this->client->request('GET', '/comptes');
        self::assertStringContainsString('Livret-Secret-5e2c', $this->body());
    }

    public function testThePasswordLinkNeedsUnlockedActionsAndExpiresAfterADay(): void
    {
        $user = TestUsers::findOrCreate(static::getContainer());
        $this->submit("/admin/utilisateurs/{$user->value}/mot-de-passe", [], '/admin/utilisateurs');
        self::assertEmailCount(1);
        $notice = self::getMailerMessage();
        self::assertNotNull($notice);
        self::assertEmailTextBodyContains($notice, 'si vous n\'avez rien demandé, prévenez-le');
        self::assertEmailTextBodyNotContains($notice, '/mot-de-passe-oublie/', 'the link is not in the notice');
        $link = $this->passwordLink($user->value);

        $this->submit('/admin/utilisateurs/verrouiller', [], '/admin/utilisateurs');
        $this->submit("/admin/utilisateurs/{$user->value}/mot-de-passe", [], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Lecture seule');
        self::assertSame(2, self::queryInt("SELECT COUNT(*) FROM one_time_tokens WHERE purpose = 'password_reset'"), 'no third link');

        $this->client->getCookieJar()->clear();
        self::clock()->sleep(86_400);
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testAnAccountThatNeverHadAPasswordGetsAnActivationLinkInstead(): void
    {
        $this->submit('/admin/utilisateurs', ['identifier' => 'invite-local'], '/admin/utilisateurs');
        $user = self::service(UserRepository::class)->findByEmail('invite-local');
        self::assertNotNull($user);
        $this->client->request('GET', '/admin/utilisateurs');
        $action = "/admin/utilisateurs/{$user['id']->value}/mot-de-passe";
        self::assertSelectorNotExists("form[action=\"$action\"]");

        $this->submit($action, [], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'donnez-lui un lien d\'activation');
    }

    public function testATakenIdentifierIsRefused(): void
    {
        $this->submit('/admin/utilisateurs', ['identifier' => self::EMAIL], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Un compte existe déjà');
    }

    public function testASuspendedUserCannotSignInUntilReactivated(): void
    {
        $id = TestUsers::findOrCreate(static::getContainer());
        $this->submit("/admin/utilisateurs/{$id->value}/suspendre", [], '/admin/utilisateurs');
        self::assertResponseRedirects('/admin/utilisateurs', Response::HTTP_SEE_OTHER);

        $this->client->getCookieJar()->clear();
        $this->submitPassword();
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSelectorTextContains('.flash-error', 'Ce compte est suspendu');

        self::assertTrue(self::service(UserRepository::class)->isSuspended($id));
        $this->client->getCookieJar()->clear();
        self::clock()->sleep(30);
        $this->adminLogIn($this->secret);
        $this->unlock();
        $this->submit("/admin/utilisateurs/{$id->value}/reactiver", [], '/admin/utilisateurs');
        self::assertFalse(self::service(UserRepository::class)->isSuspended($id));
    }

    public function testSuspendingOrReactivatingTwiceRecordsAndTellsOnce(): void
    {
        $id = TestUsers::findOrCreate(static::getContainer());
        $administration = self::service(\Patrimeter\Application\Admin\UserAdministration::class);
        $journal = self::service(AdminJournal::class);
        $entries = count($journal->latest());

        self::assertTrue($administration->reactivate($id), 'an active account stays active');
        self::assertCount($entries, $journal->latest(), 'nothing recorded for an account that was not suspended');
        self::assertTrue($administration->suspend($id));
        $since = self::service(\Doctrine\DBAL\Connection::class)->fetchOne('SELECT suspended_at FROM users WHERE id = ?', [$id->value]);
        self::clock()->sleep(60);
        self::assertTrue($administration->suspend($id), 'a form sent twice');
        self::assertSame($since, self::service(\Doctrine\DBAL\Connection::class)->fetchOne('SELECT suspended_at FROM users WHERE id = ?', [$id->value]), 'the date of the suspension stays');
        self::assertTrue($administration->reactivate($id));
        self::assertTrue($administration->reactivate($id));
        self::assertSame(['Utilisateur réactivé', 'Utilisateur suspendu'], array_slice(array_column($journal->latest(), 'label'), 0, 2));
        self::assertCount($entries + 2, $journal->latest());
    }

    public function testTheTotpOfAUserCanBeReset(): void
    {
        $id = TestUsers::findOrCreate(static::getContainer());
        $this->submit("/admin/utilisateurs/{$id->value}/totp", [], '/admin/utilisateurs');

        self::assertFalse(self::service(UserRepository::class)->find($id)['totp_enabled'] ?? true);
    }

    public function testDeletionNeedsTheIdentifierThenIsImmediate(): void
    {
        $id = TestUsers::findOrCreate(static::getContainer());
        $this->submit("/admin/utilisateurs/{$id->value}/supprimer", ['confirm_identifier' => 'autre@example.test'], '/admin/utilisateurs');
        self::assertNotNull(self::service(UserRepository::class)->find($id));

        $this->submit("/admin/utilisateurs/{$id->value}/supprimer", ['confirm_identifier' => self::EMAIL], '/admin/utilisateurs');
        self::assertResponseRedirects('/admin/utilisateurs', Response::HTTP_SEE_OTHER);
        self::assertNull(self::service(UserRepository::class)->find($id));
        self::assertSame('Utilisateur supprimé', self::service(AdminJournal::class)->latest()[0]['label']);
    }

    /** One action on several accounts ticked; deleting them asks for their number, and demonstration accounts are left out. */
    public function testOneActionAppliesToTheAccountsTicked(): void
    {
        $first = TestUsers::findOrCreate(static::getContainer());
        $users = self::service(UserRepository::class);
        $this->submit('/admin/utilisateurs', ['identifier' => 'second@example.test'], '/admin/utilisateurs');
        $second = $users->findByEmail('second@example.test')['id'] ?? null;
        self::assertNotNull($second);
        $crawler = $this->client->request('GET', '/admin/utilisateurs');
        self::assertCount(2, $crawler->filter('.admin-users input.admin-user-check[form="bulk-users"]'));
        self::assertSame(['', 'suspend', 'reactivate', 'totp', 'delete'], $crawler->filter('#bulk-action option')->extract(['value']));
        $ids = [$first->value, $second->value];

        $this->submit('/admin/utilisateurs/lot', ['action' => 'suspend', 'ids' => $ids], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', '2 comptes suspendus');
        self::assertTrue($users->isSuspended($first) && $users->isSuspended($second));

        $this->submit('/admin/utilisateurs/lot', ['action' => 'delete', 'ids' => $ids, 'confirm' => '1'], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'rien n\'a été supprimé');
        self::assertNotNull($users->find($first));

        $this->submit('/admin/utilisateurs/lot', ['action' => 'delete', 'ids' => [...$ids, 'not-an-id'], 'confirm' => '2'], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', '2 comptes et leurs données supprimés');
        self::assertNull($users->find($first));
        self::assertNull($users->find($second));
        self::assertSame(['Utilisateur supprimé', 'Utilisateur supprimé'], array_slice(array_column(self::service(AdminJournal::class)->latest(), 'label'), 0, 2), 'each account in the journal');

        $this->submit('/admin/utilisateurs/lot', ['action' => 'suspend', 'ids' => []], '/admin/utilisateurs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'Cochez au moins un compte');
    }

    public function testASuspensionEndsASessionStillSettingUpItsAuthenticatorApp(): void
    {
        $this->client->getCookieJar()->clear();
        $id = TestUsers::create(static::getContainer(), 'en-cours@example.test', totp: false);
        $this->submitPassword('en-cours@example.test');
        $this->client->request('GET', '/securite/application');
        self::assertResponseIsSuccessful();

        self::service(\Patrimeter\Application\Admin\UserAdministration::class)->suspend($id);
        $this->client->request('GET', '/securite/application');
        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);

        // Reactivated: a new sign-in is needed, the old session stays closed.
        self::service(\Patrimeter\Application\Admin\UserAdministration::class)->reactivate($id);
        $this->client->request('GET', '/securite/application');
        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);
    }

    /** Unlocks the actions with the next code of the admin's app (the sign-in spent the current one). */
    private function passwordLink(string $user): string
    {
        $this->submit("/admin/utilisateurs/$user/mot-de-passe", [], '/admin/utilisateurs');
        self::assertResponseRedirects('/admin/utilisateurs', Response::HTTP_SEE_OTHER);
        $message = $this->client->followRedirect()->filter('.flash-success')->text();
        self::assertStringContainsString('valable 24 heures', $message);
        self::assertSame(1, preg_match('#http://localhost(/mot-de-passe-oublie/\S+)#', $message, $link), $message);

        return $link[1];
    }

    private function unlock(): void
    {
        self::clock()->sleep(30);
        $this->submit('/admin/utilisateurs/deverrouiller', ['code' => $this->code()], '/admin/utilisateurs');
        self::assertResponseRedirects('/admin/utilisateurs', Response::HTTP_SEE_OTHER);
    }

    private function code(): string
    {
        return TestUsers::totpCode(static::getContainer(), 0, $this->secret);
    }
}
