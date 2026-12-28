<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Doctrine\DBAL\Connection;
use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\GameRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;

/** Deletion of one's own account from My account > Profile: confirmations, then nothing of the user is left. */
final class AccountDeletionTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    /**
     * Tables of the access to the account, kept by a reset: every other table with a user_id column holds portfolio
     * data and must be emptied for the owner (a new table forgotten in PortfolioReset fails here).
     */
    private const array ACCESS_TABLES = [
        'users', 'auth_events', 'backup_codes', 'key_envelopes', 'webauthn_credentials', 'trusted_browsers',
        'user_sessions', 'one_time_tokens', 'api_grants', 'oauth_codes', 'demo_accounts',
        'subscriptions',
    ];

    public function testPortfolioResetRequiresThePasswordAndOnlyErasesTheOwnersPortfolio(): void
    {
        $owner = self::owner();
        self::createAccount('Livret', 'livret_a');
        self::createFamilyMember($owner, 'Alex', 'Livret', 100);
        $neighbour = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        self::createAccount('Livret', 'livret_a', '2025-01-01', $neighbour);
        foreach ([['confirm' => '1', 'password' => 'invalid'], ['password' => self::PASSWORD]] as $invalid) {
            $this->submit('/securite/reinitialiser-les-donnees', $invalid, '/securite');
            self::assertResponseRedirects('/securite', Response::HTTP_SEE_OTHER);
            self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM accounts WHERE user_id = ?', [$owner->value]));
        }
        $this->submit('/securite/reinitialiser-les-donnees', ['password' => self::PASSWORD, 'confirm' => '1'], '/securite');
        self::assertResponseRedirects('/', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorExists('#welcome-title');
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM family_members WHERE user_id = ?', [$owner->value]));
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM accounts WHERE user_id = ?', [$neighbour->value]));
    }

    public function testPortfolioResetErasesEveryPortfolioTableKeepsTheAccessAndNotifiesTheOwner(): void
    {
        $owner = self::owner();
        $neighbour = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        $connection = self::service(Connection::class);
        foreach ([$owner, $neighbour] as $user) {
            $account = self::createAccount('Livret A', 'livret_a', '2025-01-01', $user);
            self::service(StatementRepository::class)->save($user, $account, Month::fromString('2026-11'), 100_000);
            $connection->insert('approximate_statements', ['user_id' => $user->value, 'account_id' => $account, 'month' => '2026-11']);
            $connection->insert('ownership_shares', ['user_id' => $user->value, 'account_id' => $account, 'effective_month' => '2026-01', 'ciphertext' => 'sealed']);
            self::createBudget($user, 'Flo', 'Logement', 'Loyer', 80_000);
            self::createFamilyMember($user, 'Alex', 'Livret d\'Alex', 100_000);
            foreach (['savings_goals', 'custom_indicators', 'carbure_links', 'simulation_scenarios', 'projection_scenarios', 'credit_scenarios'] as $table) {
                $connection->insert($table, ['user_id' => $user->value, 'ciphertext' => 'sealed']);
            }
            $connection->insert('entry_reminders', ['user_id' => $user->value, 'rhythm' => 'date:5', 'hour' => 9, 'locale' => 'fr', 'handled_until' => '']);
            self::service(GameRepository::class)->saveSavingsRateTarget($user, 20);
        }
        $portfolioTables = [];
        foreach ($connection->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table'") as $table) {
            self::assertIsString($table);
            $columns = $connection->fetchFirstColumn('SELECT name FROM pragma_table_info(?)', [$table]);
            if (in_array('user_id', $columns, true) && !in_array($table, self::ACCESS_TABLES, true)) {
                $portfolioTables[] = $table;
            }
        }
        self::assertGreaterThan(12, count($portfolioTables));
        foreach ($portfolioTables as $table) {
            self::assertGreaterThan(0, self::queryInt("SELECT COUNT(*) FROM \"$table\" WHERE user_id = ?", [$owner->value]), "$table seeded");
        }
        $envelopes = self::queryInt('SELECT COUNT(*) FROM key_envelopes WHERE user_id = ?', [$owner->value]);

        $this->submit('/securite/reinitialiser-les-donnees', ['password' => self::PASSWORD, 'confirm' => '1'], '/securite');

        self::assertResponseRedirects('/', Response::HTTP_SEE_OTHER);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', 'Patrimeter : données patrimoniales réinitialisées');
        self::assertEmailTextBodyContains($email, 'Votre compte et vos moyens de connexion sont conservés.');
        foreach ($portfolioTables as $table) {
            self::assertSame(0, self::queryInt("SELECT COUNT(*) FROM \"$table\" WHERE user_id = ?", [$owner->value]), $table);
            self::assertGreaterThan(0, self::queryInt("SELECT COUNT(*) FROM \"$table\" WHERE user_id = ?", [$neighbour->value]), "$table of the neighbour");
        }
        self::assertSame($envelopes, self::queryInt('SELECT COUNT(*) FROM key_envelopes WHERE user_id = ?', [$owner->value]));
        self::assertSame(1, self::queryInt("SELECT COUNT(*) FROM auth_events WHERE user_id = ? AND type = 'portfolio_reset'", [$owner->value]));

        // Still signed in, the data still readable: the first start again, and a new account works.
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Vos données patrimoniales ont été réinitialisées.');
        self::assertSelectorExists('#welcome-title');
        self::createAccount('Nouveau livret', 'livret_a');
        $this->client->request('GET', '/comptes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Nouveau livret');
    }

    public function testAResetWhoseJournalEntryFailsKeepsThePortfolio(): void
    {
        $owner = self::owner();
        self::createAccount('Livret A', 'livret_a');
        self::createFamilyMember($owner, 'Alex', 'Livret d\'Alex', 100_000);
        // The journal refuses this event only: the identity confirmation before it is still recorded.
        self::service(Connection::class)->executeStatement(
            "CREATE TEMP TRIGGER journal_down BEFORE INSERT ON auth_events WHEN NEW.type = 'portfolio_reset'
             BEGIN SELECT RAISE(ABORT, 'journal unavailable'); END",
        );

        $this->submit('/securite/reinitialiser-les-donnees', ['password' => self::PASSWORD, 'confirm' => '1'], '/securite');

        self::assertResponseStatusCodeSame(Response::HTTP_INTERNAL_SERVER_ERROR);
        self::assertEmailCount(0);
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM accounts WHERE user_id = ?', [$owner->value]));
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM family_members WHERE user_id = ?', [$owner->value]));
        self::assertSame(0, self::queryInt("SELECT COUNT(*) FROM auth_events WHERE user_id = ? AND type = 'portfolio_reset'", [$owner->value]));
    }

    public function testTheFormAppearsOnlyAfterTheIdentityIsConfirmed(): void
    {
        $this->client->request('GET', '/securite');
        self::assertSelectorTextContains('#delete-account-title', 'Supprimer mon compte');
        self::assertSelectorNotExists('form[action="/securite/supprimer-le-compte"]');
        self::assertSelectorExists('.danger-zone input[name="_return"][value="/securite"]');

        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite'], '/securite');
        $crawler = $this->client->followRedirect();
        $form = $crawler->filter('form[action="/securite/supprimer-le-compte"]');
        self::assertCount(1, $form);
        self::assertNotNull($form->attr('data-confirm'), 'last dialog before deleting');
        $email = $form->filter('input#delete_email[type="email"][name="confirm_email"][required]');
        self::assertCount(1, $email, 'the address of the account to type again');
        self::assertStringContainsString(self::EMAIL, $form->filter('label[for="delete_email"]')->text());
    }

    public function testDeletionNeedsARecentIdentityConfirmationAndTheAddressOfTheAccount(): void
    {
        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => self::EMAIL], '/securite');
        self::assertResponseRedirects('/securite', Response::HTTP_SEE_OTHER);
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM users WHERE id = ?', [self::owner()->value]));

        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite'], '/securite');
        foreach (['', 'autre@example.test', 'confirm'] as $typed) {
            $this->submit('/securite/supprimer-le-compte', ['confirm_email' => $typed, 'confirm' => '1'], '/securite');
            self::assertResponseRedirects('/securite', Response::HTTP_SEE_OTHER);
            $this->client->followRedirect();
            self::assertStringContainsString('L\'adresse saisie n\'est pas celle du compte', $this->flashes(), $typed);
            self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM users WHERE id = ?', [self::owner()->value]));
        }
    }

    public function testTheAddressIsComparedWithoutCaseNorSurroundingSpaces(): void
    {
        $owner = self::owner(); // before the deletion: owner() creates the user again when missing
        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite'], '/securite');
        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => '  ' . strtoupper(self::EMAIL) . ' '], '/securite');

        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM users WHERE id = ?', [$owner->value]));
    }

    public function testAnAccountWithALoginTypesItsLoginToDeleteItself(): void
    {
        // Account created without email (instance without SMTP): a field of type "email" would refuse its login in the
        // browser, and the account could not delete itself.
        $user = TestUsers::create(static::getContainer(), 'nico');
        $this->submit('/deconnexion', [], '/securite');
        self::clock()->sleep(30); // the same TOTP code is accepted only once
        $this->logIn('nico');
        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite'], '/securite');
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.profile', 'Identifiant de connexion');
        $form = $crawler->filter('form[action="/securite/supprimer-le-compte"]');
        self::assertCount(1, $form->filter('input#delete_email[type="text"][name="confirm_email"][required]'));
        self::assertStringContainsString('l\'identifiant de votre compte : nico', $form->filter('label[for="delete_email"]')->text());

        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => 'nicolas'], '/securite');
        $this->client->followRedirect();
        self::assertStringContainsString('L\'identifiant saisi n\'est pas celui du compte', $this->flashes());
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM users WHERE id = ?', [$user->value]));

        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => ' NICO '], '/securite');
        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM users WHERE id = ?', [$user->value]));
        self::assertEmailCount(0, message: 'no address, no email');
    }

    public function testDeletionRemovesTheUserAndAllTheirDataAndSignsOut(): void
    {
        $owner = self::owner();
        $account = self::createAccount('Livret A', 'livret_a');
        self::service(StatementRepository::class)->save($owner, $account, Month::fromString('2026-11'), 100_000);
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(HouseholdBudget::class)->saveHousehold($owner, new Household([1 => 'Flo'], [], 3, 1), 'fr');
        self::createFamilyMember($owner, 'Alex', 'Livret d\'Alex', 100_000);
        $neighbour = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        self::createAccount('Compte du voisin', 'compte_courant', '2025-01-01', $neighbour);

        $this->submit('/securite/confirmer', ['password' => self::PASSWORD, '_return' => '/securite'], '/securite');
        $this->submit('/securite/supprimer-le-compte', ['confirm_email' => self::EMAIL], '/securite');

        self::assertResponseRedirects('/connexion', Response::HTTP_SEE_OTHER);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', 'Patrimeter : compte supprimé');
        self::assertEmailTextBodyContains($email, 'Votre compte et toutes ses données ont été supprimés.');

        // Nothing of the user is left, in any table; the neighbour keeps their data.
        $connection = self::service(Connection::class);
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM users WHERE id = ?', [$owner->value]));
        $tables = $connection->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'table'");
        $checked = 0;
        foreach ($tables as $table) {
            self::assertIsString($table);
            $columns = $connection->fetchFirstColumn('SELECT name FROM pragma_table_info(?)', [$table]);
            if (in_array('user_id', $columns, true)) {
                self::assertSame(0, self::queryInt("SELECT COUNT(*) FROM \"$table\" WHERE user_id = ?", [$owner->value]), $table);
                ++$checked;
            }
        }
        self::assertGreaterThan(10, $checked);
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM accounts WHERE user_id = ?', [$neighbour->value]));

        // Signed out: the message on the sign-in page, then the pages ask to sign in again.
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Votre compte et toutes ses données ont été supprimés.');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/connexion');
    }
}
