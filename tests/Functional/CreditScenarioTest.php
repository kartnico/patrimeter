<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Budget\BudgetGroup;
use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Month;
use Patrimeter\Domain\Simulation\CreditScenario;
use Patrimeter\Domain\Simulation\Purchase;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\CreditScenarioRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Patrimeter\Tests\Support\TestUsers;
use Symfony\Component\HttpFoundation\Response;

/** Simulation › Crédit: purchases kept under a name, opened again, changed, copied and deleted; encrypted. */
final class CreditScenarioTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    public function testACreditIsSavedOpenedChangedCopiedAndDeleted(): void
    {
        $this->household();
        $crawler = $this->client->request('GET', '/simulation/credit');
        $this->client->submit($crawler->selectButton('Enregistrer')->form(['prix' => '24 000,50', 'apport' => '4 000', 'duree' => '48', 'taux' => '5,5', 'valeur' => '-15', 'nom' => 'Voiture de Sam']));

        $id = self::queryInt('SELECT MAX(id) FROM credit_scenarios');
        self::assertResponseRedirects("/simulation/credit?scenario=$id#credit", Response::HTTP_SEE_OTHER);
        $ciphertext = self::service(Connection::class)->fetchOne('SELECT ciphertext FROM credit_scenarios');
        self::assertIsString($ciphertext);
        self::assertStringNotContainsString('Voiture', $ciphertext, 'encrypted');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Scénario « Voiture de Sam » enregistré.');
        self::assertSelectorTextSame('#credit-form-title', 'Voiture de Sam');
        self::assertSelectorTextContains('.sim-card[aria-current="true"] .sim-card-title', 'Voiture de Sam');
        foreach (['prix' => '24000,50', 'apport' => '4000', 'duree' => '48', 'taux' => '5,5', 'valeur' => '-15', 'nom' => 'Voiture de Sam'] as $field => $value) {
            self::assertInputValueSame($field, $value);
        }
        self::assertSelectorExists('#resultats');

        // "Enregistrer" changes the one opened; "Calculer" keeps it open.
        $this->client->submit($this->client->getCrawler()->selectButton('Enregistrer')->form(['duree' => '60']));
        self::assertResponseRedirects("/simulation/credit?scenario=$id#credit", Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertInputValueSame('duree', '60');
        $this->client->submit($this->client->getCrawler()->selectButton('Calculer')->form(['duree' => '36']));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#credit-form-title', 'Voiture de Sam');
        self::assertSame(60, self::service(CreditScenarioRepository::class)->find(self::owner(), $id)?->purchase->credit->months, 'nothing saved');

        $this->client->submit($this->client->getCrawler()->selectButton('Enregistrer comme nouveau scénario')->form(['nom' => 'Voiture, 3 ans']));
        self::assertResponseRedirects(null, Response::HTTP_SEE_OTHER);
        self::assertSame(2, self::queryInt('SELECT COUNT(*) FROM credit_scenarios'));

        $this->client->request('GET', '/saisie/scenarios');
        self::assertSame(['Voiture de Sam', 'Voiture, 3 ans'], $this->client->getCrawler()->filter('#credit-list-title + ul .ledger-name')->each(static fn($link): string => $link->text()));
        self::assertSelectorExists(sprintf('#credit-list-title + ul a[href="/simulation/credit?scenario=%d#credit"]', $id));

        $crawler = $this->client->request('GET', "/simulation/credit?scenario=$id");
        $this->client->submit($crawler->filter('.sim-delete')->form());
        self::assertResponseRedirects('/simulation/credit', Response::HTTP_SEE_OTHER);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Scénario « Voiture de Sam » supprimé.');
        self::assertSame(1, self::queryInt('SELECT COUNT(*) FROM credit_scenarios'));
    }

    public function testSavingNeedsANameAndKeepsTheResults(): void
    {
        $this->household();
        $crawler = $this->client->request('GET', '/simulation/credit');
        $this->client->submit($crawler->selectButton('Enregistrer')->form(['nom' => '']));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#err-nom', 'Donnez un nom au scénario, de 60 caractères au plus.');
        self::assertSelectorExists('#credit-name[aria-invalid="true"]');
        self::assertSelectorExists('#resultats');
        self::assertSame(0, self::queryInt('SELECT COUNT(*) FROM credit_scenarios'));
    }

    /** At most ten: then no new one is offered, and one sent anyway is refused. */
    public function testTenAtMost(): void
    {
        $this->household();
        $scenarios = self::service(CreditScenarioRepository::class);
        for ($index = 1; $index <= CreditScenarioRepository::MAX_SCENARIOS; ++$index) {
            $scenarios->create(self::owner(), new CreditScenario(0, "Crédit $index", new Purchase(10_000_00, 0, 12, 300)));
        }
        $crawler = $this->client->request('GET', '/simulation/credit');
        self::assertCount(0, $crawler->selectButton('Enregistrer'));
        self::assertSelectorTextContains('.credit-save', 'Vous avez déjà 10 scénarios de crédit');
        $this->client->request('GET', '/saisie/scenarios/choix');
        self::assertSelectorTextContains('.scenario-kinds', 'Il faut un budget du mois, et moins de dix scénarios de crédit.');

        $this->client->request('POST', '/simulation/credit/enregistrer', ['_csrf' => $this->csrfToken(), 'nom' => 'De trop', 'prix' => '1000', 'duree' => '12', 'taux' => '3']);
        self::assertResponseRedirects('/simulation/credit', Response::HTTP_SEE_OTHER);
        self::assertSame(CreditScenarioRepository::MAX_SCENARIOS, self::queryInt('SELECT COUNT(*) FROM credit_scenarios'));
    }

    /** "+ Nouveau scénario" offers a credit once the budget is there; the address of another user's scenario: 404. */
    public function testTheKindPageAndAnotherUsersScenario(): void
    {
        $this->client->request('GET', '/saisie/scenarios/choix');
        self::assertSelectorTextContains('.scenario-kinds', 'Il faut un budget du mois, et moins de dix scénarios de crédit.');
        $this->household();
        $this->client->request('GET', '/saisie/scenarios/choix');
        self::assertSelectorExists('.scenario-kinds a[href="/simulation/credit#credit"]');

        $other = TestUsers::create(static::getContainer(), TestUsers::OTHER_EMAIL);
        TestUsers::unlock(static::getContainer(), $other);
        $theirs = self::service(CreditScenarioRepository::class)->create($other, new CreditScenario(0, 'Le leur', new Purchase(10_000_00, 0, 12, 300)));
        foreach (["?scenario=$theirs", '?scenario=abc', '?scenario=0'] as $query) {
            $this->client->request('GET', '/simulation/credit' . $query);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, $query);
        }
    }

    /** Camille earns €4,200 a month, Sam €1,600; needs €3,100, wants €1,100, savings €1,600. */
    private function household(): void
    {
        $owner = self::owner();
        TestUsers::unlock(static::getContainer(), $owner);
        $budgets = self::service(BudgetRepository::class);
        $budgets->saveHousehold($owner, new Household([Household::FIRST_ADULT => 'Camille', Household::SECOND_ADULT => 'Sam']));
        $lines = [];
        foreach ([['Logement', BudgetGroup::Needs, 3_100_00], ['Loisirs', BudgetGroup::Wants, 1_100_00], ['Épargne', BudgetGroup::Savings, 1_600_00]] as [$name, $group, $cents]) {
            $lines[$budgets->createLine($owner, $budgets->createCategory($owner, $name, $group, null), $name)] = $cents;
        }
        $budgets->saveBudget($owner, new MonthlyBudget(Month::fromString('2026-11'), [Household::FIRST_ADULT => 4_200_00, Household::SECOND_ADULT => 1_600_00], $lines));
    }
}
