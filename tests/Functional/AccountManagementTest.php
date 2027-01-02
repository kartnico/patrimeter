<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Account;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\LoanMode;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Nature;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\HttpFoundation\Response;

final class AccountManagementTest extends FunctionalTestCase
{
    private const string LIVRET_A = '4';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testEmptyList(): void
    {
        $this->client->request('GET', '/comptes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.empty-state h2', 'Pas encore de compte');
        self::assertCount(1, $this->client->getCrawler()->filter('a.btn-primary[href="/comptes/nouveau"]'), 'one way forward, in the middle of the page');
    }

    /** First, what to add: a tile per kind, properties included, and every type within reach of the search. */
    public function testAddingStartsWithAKindInEverydayWords(): void
    {
        $crawler = $this->client->request('GET', '/comptes/nouveau');

        self::assertSame(
            ['Compte courant', 'Livret', 'Assurance-vie', 'PEA, compte-titres', 'PER, épargne salariale', 'Crypto', 'Bien immobilier', 'SCPI', 'Crédit', 'Or, objets de valeur', 'Entreprise', 'Autre'],
            $crawler->filter('.kinds .kind strong')->each(static fn($kind): string => $kind->text()),
        );
        self::assertSame('/comptes/nouveau?famille=livret', $crawler->filter('.kinds a:contains("Livret A, LDDS")')->attr('href'));
        self::assertSame('/biens/nouveau?famille=scpi', $crawler->filter('.kinds a:contains("OPCI")')->attr('href'));
        // Shown by add.js: 54 types, less the two that only "Autre" has.
        $types = $crawler->filter('[data-kind-search][hidden] [data-kind-results] li[hidden] a');
        self::assertCount(52, $types);
        self::assertSame('/comptes/nouveau?famille=credit&type=credit_conso', $types->reduce(static fn($link): bool => $link->text() === 'Crédit à la consommation')->attr('href'));
        self::assertStringContainsString('appartement', (string) $types->reduce(static fn($link): bool => $link->text() === 'Location nue')->attr('data-words'));

        // An unknown kind: the tiles again.
        $this->client->request('GET', '/comptes/nouveau?famille=inconnue');
        self::assertSelectorExists('.kinds');
    }

    public function testAKindOnlyAsksForWhatItNeeds(): void
    {
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=livret');

        self::assertSelectorTextContains('h1', 'Livret');
        self::assertSelectorExists('.page-head a[href="/comptes/nouveau"]');
        self::assertSame(['Livret A', 'LDDS', 'LEP', 'Livret jeune', 'PEL / CEL', 'Livret bancaire / compte à terme'], $crawler->filter('.type-choices label')->each(static fn($choice): string => $choice->text()));
        self::assertCount(0, $crawler->filter('input[name="type_id"][checked]'), 'nothing chosen for the user');
        self::assertSelectorNotExists('[name="nature"], [name="asset_id"]');
        // Already filled in, folded.
        self::assertSelectorExists('details.add-more:not([open]) #opened_on[value="2026-11-15"]');
        self::assertAnySelectorTextContains('.hint', 'solde de novembre 2026');

        // The type found by the search is chosen; a kind with a single type asks for none.
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=livret&type=lep');
        self::assertSame('LEP', $crawler->filter('input[name="type_id"][checked]')->attr('data-name'));
        $this->client->request('GET', '/comptes/nouveau?famille=crypto&type=lep');
        self::assertSelectorNotExists('.type-choices');
        self::assertInputValueSame('type_id', (string) self::queryInt("SELECT id FROM account_types WHERE code = 'crypto'"));

        // A property has its own form.
        $this->client->request('GET', '/comptes/nouveau?famille=bien&type=parking');
        self::assertResponseRedirects('/biens/nouveau?famille=bien&type=parking');
    }

    public function testAnAccountWithoutANameTakesTheOneOfItsType(): void
    {
        $form = $this->client->request('GET', '/comptes/nouveau?famille=bourse')->filter('main form')->form(['type_id' => (string) self::queryInt("SELECT id FROM account_types WHERE code = 'cto'"), 'initial_amount' => '1 500']);
        $this->client->submit($form);

        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        $account = self::service(AccountRepository::class)->all(self::owner())[0];
        self::assertSame('Compte-titres', $account->name, 'without what its label says in brackets');
        self::assertSame(Level::Actions, $account->level);
        self::assertSame(['2026-11' => 150_000], self::service(StatementRepository::class)->forAccount(self::owner(), $account->id));

        // The next one has a number: no two accounts look the same in the monthly update.
        $this->client->submit($form);
        self::assertEqualsCanonicalizing(['Compte-titres', 'Compte-titres 2'], self::service(AccountRepository::class)->names(self::owner()));

        // They follow the language chosen later, like every name given by Patrimeter; the user's own words never change.
        self::createAccount('Voiture 2019', 'voiture');
        $this->submit('/langue', ['locale' => 'en', '_return' => '/'], '/comptes');
        self::assertEqualsCanonicalizing(['Securities account', 'Securities account 2', 'Voiture 2019'], self::service(AccountRepository::class)->names(self::owner()));
        $this->submit('/langue', ['locale' => 'fr', '_return' => '/'], '/comptes');
        self::assertEqualsCanonicalizing(['Compte-titres', 'Compte-titres 2', 'Voiture 2019'], self::service(AccountRepository::class)->names(self::owner()));
    }

    public function testAShortFormIsShownAgainWithItsErrors(): void
    {
        $this->submit('/comptes/nouveau', ['famille' => 'livret', 'name' => 'Livret de Léa', 'initial_amount' => 'abc', 'opened_on' => '2026-02-30'], '/comptes/nouveau?famille=livret');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('.type-choices #err-type_id', 'Choisissez un type de compte.');
        self::assertSelectorExists('#err-initial_amount');
        self::assertSelectorExists('details.add-more[open] #err-opened_on', 'an error is never folded');
        self::assertInputValueSame('name', 'Livret de Léa');
        // A name left empty stays so: the one of another type would not follow.
        $this->submit('/comptes/nouveau', ['famille' => 'livret', 'type_id' => self::LIVRET_A, 'name' => '', 'initial_amount' => 'abc', 'opened_on' => '2026-01-01'], '/comptes/nouveau?famille=livret');
        self::assertInputValueSame('name', '');
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'));
    }

    /** A loan can be tied at once to the property it pays for, if it belongs to the same user. */
    public function testALoanIsAddedWithItsProperty(): void
    {
        $this->client->request('GET', '/comptes/nouveau?famille=credit');
        self::assertSelectorNotExists('#asset_id', 'no property yet');

        $house = self::createAccount('Maison', 'residence_principale');
        $savings = self::createAccount('Livret', 'livret_a');
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=credit');
        self::assertSame(['Aucun', 'Maison'], $crawler->filter('#asset_id option')->each(static fn($option): string => $option->text()));
        self::assertSelectorTextContains('label[for="initial_amount"]', 'Capital restant dû');

        $loan = ['famille' => 'credit', 'name' => 'Prêt', 'type_id' => (string) self::queryInt("SELECT id FROM account_types WHERE code = 'credit_immo_rp'"), 'opened_on' => '2026-01-01', 'initial_amount' => '90 000', 'loan_mode' => 'own'];
        foreach ([(string) $savings, '424242'] as $other) {
            $this->submit('/comptes/nouveau', ['asset_id' => $other] + $loan, '/comptes/nouveau?famille=credit');
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
            self::assertSelectorTextContains('#err-asset_id', 'Choisissez un bien.');
        }
        $this->submit('/comptes/nouveau', ['asset_id' => (string) $house] + $loan, '/comptes/nouveau?famille=credit');
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        $saved = array_values(array_filter(self::service(AccountRepository::class)->all(self::owner()), static fn(Account $account): bool => $account->isLiability()))[0];
        self::assertSame([$house, LoanMode::Own], [$saved->linkedAssetId, $saved->loanMode]);
    }

    public function testCreationFormDefaultsToToday(): void
    {
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=autre');

        self::assertSame('2026-11-15', $crawler->filter('#opened_on')->attr('value'));
        self::assertAnySelectorTextContains('.hint', 'solde de novembre 2026');
    }

    public function testPropertiesAreNotCreatedFromTheAccountForm(): void
    {
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=autre');
        self::assertCount(0, $crawler->filter('#type_id option')->reduce(static fn($o): bool => str_contains($o->text(), 'Résidence principale') || $o->text() === 'SCPI'));
        self::assertSelectorExists('.hint a[href="/biens/nouveau"]');

        // Neither a property type, nor another type disguised as a property (Real estate level, asset nature).
        foreach (['lmnp', 'livret_a'] as $code) {
            $this->submit('/comptes/nouveau', ['name' => 'Bien caché', 'type_id' => (string) self::queryInt('SELECT id FROM account_types WHERE code = ?', [$code]), 'level_code' => 'immobilier', 'nature' => 'asset', 'opened_on' => '2025-01-01'], '/comptes/nouveau');
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, $code);
            self::assertStringContainsString('se crée depuis Biens immobiliers', $this->body());
        }
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM accounts'));

        // An ordinary account does not become a property by changing it; an existing property remains editable.
        $livret = self::createAccount('Livret', 'livret_a');
        $this->submit("/comptes/$livret", ['name' => 'Livret', 'type_id' => (string) self::queryInt("SELECT id FROM account_types WHERE code = 'livret_a'"), 'level_code' => 'residence', 'nature' => 'asset', 'opened_on' => '2025-01-01'], "/comptes/$livret");
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $house = self::createAccount('Maison', 'lmnp');
        $this->submit("/comptes/$house", ['name' => 'Maison louée', 'type_id' => (string) self::queryInt("SELECT id FROM account_types WHERE code = 'lmnp'"), 'level_code' => 'immobilier', 'nature' => 'asset', 'opened_on' => '2025-01-01'], "/comptes/$house");
        self::assertResponseRedirects();
    }

    public function testTypeListBecomesATypeToFilterListWithJavaScript(): void
    {
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=autre');

        // Without JavaScript, the full list (select); app.js turns it into a filtered typing list (combobox).
        $select = $crawler->filter('select#type_id[data-combobox]');
        self::assertCount(1, $select);
        self::assertSame('Filtrer : livret, PEA, crédit…', $select->attr('data-combobox-placeholder'));
        self::assertSame('Aucun type ne correspond.', $select->attr('data-status-none'));
        self::assertSelectorExists('label[for="type_id"]');
        self::assertCount(42, $crawler->filter('#type_id optgroup option'), '54 types, minus the 12 property types');
    }

    public function testTangibleAssetsAreAlternativeTypes(): void
    {
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=autre');

        $exotic = $crawler->filter('#type_id optgroup')->reduce(static fn($group): bool => $group->attr('label') === 'Exotique');
        self::assertSame(
            ['Parts de société non cotée (entreprise, holding)', 'Compte courant d\'associé', 'Capital-investissement (FCPR, FCPI, FIP)', 'Crowdfunding', 'Cryptomonnaies', 'GFI / GFV', 'Or', 'Argent (métal)', 'Platine, palladium et autres métaux précieux', 'Bijoux', 'Montres', 'Œuvres d\'art et objets de collection', 'Vins et spiritueux', 'Voiture', 'Moto', 'Autre actif'],
            $exotic->filter('option')->each(static fn($option): string => $option->text()),
        );
        $watch = $exotic->filter('option')->reduce(static fn($option): bool => $option->text() === 'Montres');
        self::assertSame('exotique', $watch->attr('data-level'));
        self::assertSame('asset', $watch->attr('data-nature'));
    }

    public function testAccountsAreListedByLevelForALoggedInUser(): void
    {
        self::createAccount('Mon livret', 'livret_a');

        $this->client->request('GET', '/comptes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.account-name', 'Mon livret');
        self::assertSelectorNotExists('.empty-state');
    }

    public function testInvalidFormIsShownAgainWithErrors(): void
    {
        $this->submit('/comptes/nouveau', ['name' => '', 'type_id' => '999', 'opened_on' => '2026-02-30', 'initial_amount' => '12,345']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-name', 'Indiquez un nom de 1 à 80 caractères.');
        self::assertSelectorTextContains('#err-type_id', 'Choisissez un type de compte.');
        self::assertSelectorTextContains('#err-opened_on', 'Date d\'ouverture invalide');
        self::assertSelectorTextContains('#err-initial_amount', '2 décimales maximum');
        self::assertSelectorExists('#name[aria-invalid="true"][aria-describedby="err-name"]');
        self::assertSame([], self::service(AccountRepository::class)->all(self::owner()));
    }

    public function testCreateWithInitialBalanceRecordsTheCurrentMonth(): void
    {
        $this->submit('/comptes/nouveau', [
            'name' => 'Livret A <script>', 'type_id' => self::LIVRET_A, 'level_code' => '', 'nature' => '',
            'opened_on' => '2024-01-15', 'initial_amount' => '12 345,67',
        ]);

        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('Compte « Livret A <script> » créé.', $this->flashes());
        self::assertStringNotContainsString('<script>', $this->body(), 'nom échappé');

        $account = self::onlyAccount();
        self::assertSame(Level::Precaution, $account->level, 'niveau par défaut du type');
        self::assertSame(Nature::Asset, $account->nature);
        self::assertSame(['2026-11' => 1234567], self::service(StatementRepository::class)->forAccount(self::owner(), $account->id));
    }

    public function testInitialBalanceOfAnAccountOpenedLaterUsesItsOpeningMonth(): void
    {
        $this->submit('/comptes/nouveau', ['name' => 'PEA', 'type_id' => '11', 'opened_on' => '2027-02-01', 'initial_amount' => '100']);

        self::assertSame(['2027-02' => 10000], self::service(StatementRepository::class)->forAccount(self::owner(), self::onlyAccount()->id));
    }

    public function testUpdate(): void
    {
        $id = $this->createLivretA();
        $this->submit("/comptes/$id", ['name' => 'Livret A renommé', 'type_id' => self::LIVRET_A, 'level_code' => 'fonds_euros', 'nature' => 'asset', 'opened_on' => '2024-01-01']);

        self::assertResponseRedirects("/comptes/$id", Response::HTTP_SEE_OTHER);
        self::assertSame('Livret A renommé', self::onlyAccount()->name);
        self::assertSame(Level::FondsEuros, self::onlyAccount()->level);
    }

    public function testOpeningDateMustPrecedeClosingDate(): void
    {
        $id = $this->createLivretA();
        $this->submit("/comptes/$id/archiver", ['closed_on' => '2025-06-30']);
        $this->submit("/comptes/$id", ['name' => 'Livret A', 'type_id' => self::LIVRET_A, 'opened_on' => '2025-07-01']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-opened_on', 'doit précéder la date de clôture');
    }

    public function testArchiveRequiresAValidClosingDate(): void
    {
        $id = $this->createLivretA();
        $this->submit("/comptes/$id/archiver", ['closed_on' => '2023-12-31']);

        self::assertResponseRedirects("/comptes/$id", Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('Date de clôture invalide', $this->flashes());
        self::assertNull(self::onlyAccount()->closedOn);
    }

    public function testArchiveAndReactivate(): void
    {
        $id = $this->createLivretA();
        $this->submit("/comptes/$id/archiver", ['closed_on' => '2026-10-31']);
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        self::assertSame('2026-10-31', self::onlyAccount()->closedOn);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.archived', 'clôturé le 31/10/2026');

        $this->submit("/comptes/$id/reactiver");
        self::assertNull(self::onlyAccount()->closedOn);
    }

    public function testDeleteRemovesTheAccountAndItsStatements(): void
    {
        $id = $this->createLivretA();
        $this->submit("/comptes/$id/supprimer");

        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        self::assertSame([], self::service(AccountRepository::class)->all(self::owner()));
        self::assertSame([], self::service(StatementRepository::class)->all(self::owner()));
    }

    public function testStatementCorrection(): void
    {
        $id = $this->createLivretA();

        $this->submit("/comptes/$id/releves", ['mois' => '2025-06', 'montant' => '9 000']);
        self::assertResponseRedirects("/comptes/$id", Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertStringContainsString('Solde de juin 2025 enregistré.', $this->flashes());
        self::assertSelectorTextContains('table.statements', 'juin 2025');

        $this->submit("/comptes/$id/releves/2025-06/supprimer");
        self::assertArrayNotHasKey('2025-06', self::service(StatementRepository::class)->forAccount(self::owner(), $id));
    }

    /** What one comes to see: the last balance known and its month; nothing before the first one. */
    public function testAnAccountStartsWithItsLastKnownBalance(): void
    {
        $id = self::createAccount('Crédit auto', 'credit_conso');
        $this->client->request('GET', "/comptes/$id");
        self::assertSelectorNotExists('.account-balance');

        self::service(StatementRepository::class)->save(self::owner(), $id, Month::fromString('2026-09'), 500000);
        self::service(StatementRepository::class)->save(self::owner(), $id, Month::fromString('2026-10'), 480000);
        $this->client->request('GET', "/comptes/$id");
        self::assertSelectorTextSame('.account-balance', "−4\u{202F}800,00\u{A0}€ solde d’octobre 2026", 'a debt, as on the other pages');
    }

    public function testStatementValidation(): void
    {
        $id = $this->createLivretA();

        foreach ([
            ['mois' => '2025-13', 'montant' => '1', 'message' => 'Mois invalide (AAAA-MM).'],
            ['mois' => '2023-12', 'montant' => '1', 'message' => 'Le compte n\'est pas ouvert en décembre 2023.'],
            ['mois' => '2025-06', 'montant' => 'abc', 'message' => 'Montant invalide'],
        ] as $case) {
            $this->submit("/comptes/$id/releves", ['mois' => $case['mois'], 'montant' => $case['montant']]);
            $this->client->followRedirect();
            self::assertStringContainsString($case['message'], $this->flashes());
        }
        self::assertSame(['2026-11' => 100000], self::service(StatementRepository::class)->forAccount(self::owner(), $id));
    }

    public function testUnknownAccountIsNotFound(): void
    {
        $this->client->request('GET', '/comptes/424242');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->submit('/comptes/424242/supprimer');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    private function createLivretA(): int
    {
        $this->submit('/comptes/nouveau', ['name' => 'Livret A', 'type_id' => self::LIVRET_A, 'opened_on' => '2024-01-01', 'initial_amount' => '1000']);

        return self::onlyAccount()->id;
    }

    private static function onlyAccount(): Account
    {
        $accounts = self::service(AccountRepository::class)->all(self::owner());
        self::assertCount(1, $accounts);

        return $accounts[0];
    }
}
