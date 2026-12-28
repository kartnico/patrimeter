<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\Month;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holder of each account in the household (Camille, Sam and their daughter Léa), chosen in the account and property
 * forms, and the Patrimoine page of one person: their accounts in full, their part of the couple's.
 */
final class HouseholdPersonTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testTheFormsOfferTheHouseholdsPeople(): void
    {
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=livret');
        self::assertSelectorNotExists('#holder', 'no household yet');

        $this->household();
        $crawler = $this->client->request('GET', '/comptes/nouveau?famille=livret');
        self::assertSame(['Camille et Sam', 'Camille', 'Sam', 'Léa'], $crawler->filter('#holder option')->each(static fn($option): string => $option->text()));
        self::assertSame('couple', $crawler->filter('#holder option[selected]')->attr('value'), 'the household by default');
        self::assertInputValueSame('holder_share', '50');
        self::assertSelectorTextContains('label[for="holder_share"]', 'Part de Camille');

        $form = $crawler->filter('main form')->form(['name' => 'Livret de Sam', 'type_id' => (string) self::queryInt("SELECT id FROM account_types WHERE code = 'livret_a'"), 'holder' => 'adulte-2']);
        $this->client->submit($form);
        self::assertResponseRedirects('/comptes', Response::HTTP_SEE_OTHER);
        $id = self::queryInt('SELECT MAX(id) FROM accounts');
        self::assertSame('adulte-2', self::service(AccountRepository::class)->find(self::owner(), $id)?->holder?->key);

        $crawler = $this->client->request('GET', "/comptes/$id");
        self::assertSame('adulte-2', $crawler->filter('#holder option[selected]')->attr('value'));
        $this->client->submit($crawler->filter('main form')->first()->form(['holder' => 'couple', 'holder_share' => 'beaucoup']));
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-holder_share', 'Part invalide');
        self::assertSelectorNotExists('[data-holder-share][hidden]', 'the couple chosen: its part shows');
        $this->client->submit($this->client->getCrawler()->filter('main form')->first()->form(['holder' => 'couple', 'holder_share' => '70']));
        self::assertResponseRedirects("/comptes/$id", Response::HTTP_SEE_OTHER);
        self::assertSame(700_000, self::service(AccountRepository::class)->find(self::owner(), $id)?->holder?->firstShare);
    }

    public function testAPropertyAndItsLoanGetTheHolder(): void
    {
        $this->household();
        $crawler = $this->client->request('GET', '/biens/nouveau');
        $this->client->submit($crawler->filter('main form')->form([
            'name' => 'Studio de Léa', 'type_id' => (string) self::queryInt("SELECT id FROM account_types WHERE code = 'lmnp'"),
            'value' => '100000', 'share' => '100', 'holder' => 'enfant-1', 'financed' => 'oui',
            'loans[0][name]' => 'Prêt du studio', 'loans[0][amount]' => '40000',
        ]));
        self::assertResponseRedirects('/biens', Response::HTTP_SEE_OTHER);
        foreach (self::service(AccountRepository::class)->all(self::owner()) as $account) {
            self::assertSame('enfant-1', $account->holder?->key, $account->name);
        }
    }

    public function testThePageOfOnePerson(): void
    {
        $this->household();
        $owner = self::owner();
        $accounts = self::service(AccountRepository::class);
        $statements = self::service(StatementRepository::class);
        $month = Month::fromString('2026-11');
        foreach ([['Livret de Camille', 'livret_a', 10_000_00, Holder::of('adulte-1')], ['PEA de Sam', 'pea', 20_000_00, Holder::of('adulte-2')], ['Livret de Léa', 'livret_a', 1_000_00, Holder::ofChild(1)], ['Compte joint', 'compte_courant', 3_000_00, Holder::of('couple', 600_000)], ['Assurance vie', 'fonds_euros', 4_000_00, null]] as [$name, $type, $cents, $holder]) {
            $id = self::createAccount($name, $type, '2025-01-01', $owner);
            $statements->save($owner, $id, $month, $cents);
            $accounts->setHolder($owner, $id, $holder);
        }

        $crawler = $this->client->request('GET', '/');
        self::assertSame(['Tout le foyer', 'Camille', 'Sam', 'Léa'], $crawler->filter('.person-filter a')->each(static fn($link): string => $link->text()));
        self::assertSame('Tout le foyer', $crawler->filter('.person-filter a[aria-current="true"]')->text());
        self::assertSame('38 000,00 €', self::plain($crawler->filter('.summary-total')->text()));
        self::assertSelectorExists('.wealth-rank');

        $crawler = $this->client->request('GET', '/?personne=adulte-1');
        self::assertSame('Camille', $crawler->filter('.person-filter a[aria-current="true"]')->text());
        self::assertSame('13 800,00 €', self::plain($crawler->filter('.summary-total')->text()), 'Livret A, 60 % of the joint account, half of the life insurance');
        self::assertSelectorTextContains('.perimeter-note', 'Part de Camille');
        self::assertSelectorNotExists('.wealth-rank');
        self::assertSelectorNotExists('.advice-card');
        self::assertStringNotContainsString('PEA de Sam', $this->body());

        $crawler = $this->client->request('GET', '/?mois=2026-11');
        self::assertSame('Camille', $crawler->filter('.person-filter a[aria-current="true"]')->text(), 'kept for the next pages');
        $crawler = $this->client->request('GET', '/?personne=enfant-1');
        self::assertSame('1 000,00 €', self::plain($crawler->filter('.summary-total')->text()));
        self::assertSelectorTextContains('.perimeter-note', 'Comptes de Léa.');
        $crawler = $this->client->request('GET', '/?personne=foyer');
        self::assertSame('38 000,00 €', self::plain($crawler->filter('.summary-total')->text()));
    }

    /** Camille and Sam, and Léa, born in 2012. */
    private function household(): void
    {
        $owner = self::owner();
        TestUsers::unlock(static::getContainer(), $owner);
        self::service(BudgetRepository::class)->saveHousehold($owner, new Household([Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam'], [1 => 'Léa'], nextChildId: 2, childBirthYears: [1 => 2012]));
    }

    private static function plain(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(["\u{202F}", "\u{00A0}"], ' ', $text)) ?? '');
    }
}
