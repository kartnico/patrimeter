<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\CustomIndicatorRepository;
use Patrimeter\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A form that creates or changes something can be left without saving it: « Annuler », beside its button, leads back to
 * where the form was opened, or to the same form, empty, when it belongs to a longer page.
 */
final class LeaveFormTest extends FunctionalTestCase
{
    /** @return iterable<string, array{string, string, string}> what the form is for => its page, its button, where « Annuler » leads */
    public static function forms(): iterable
    {
        yield 'a new account' => ['/comptes/nouveau?famille=livret', 'Ajouter le compte', '/comptes'];
        yield 'a new loan' => ['/comptes/nouveau?famille=credit', 'Ajouter le crédit', '/comptes'];
        yield 'a new account of any type' => ['/comptes/nouveau?famille=autre', 'Créer le compte', '/comptes'];
        yield 'an account' => ['/comptes/{account}', 'Enregistrer', '/comptes'];
        yield 'a new property' => ['/biens/nouveau', 'Ajouter le bien', '/biens'];
        yield 'a new goal' => ['/saisie/objectifs/nouveau', 'Créer l\'objectif', '/saisie/objectifs'];
        yield 'a new indicator' => ['/indicateurs', 'Créer l\'indicateur', '/indicateurs'];
        yield 'a new category' => ['/budget/foyer', 'Créer la catégorie', '/budget/foyer'];
        yield 'a new category of an adult' => ['/budget/foyer?personne=1', 'Créer la catégorie', '/budget/foyer?personne=1'];
        yield 'a category' => ['/budget/categories/{category}', 'Enregistrer', '/budget/foyer#categories-title'];
        yield 'an item' => ['/budget/postes/{line}', 'Enregistrer', '/budget/foyer#categories-title'];
        yield 'the link with Carbure' => ['/budget/carbure', 'Relier Carbure', '/budget'];
        yield 'a new scenario' => ['/saisie/scenarios/nouveau', 'Enregistrer ce scénario', '/saisie/scenarios'];
        yield 'a new long-term scenario' => ['/saisie/scenarios/long-terme/nouveau', 'Enregistrer ce scénario', '/saisie/scenarios'];
        yield 'a new credit' => ['/simulation/credit', 'Enregistrer', '/simulation/credit'];
    }

    #[DataProvider('forms')]
    public function testAFormCanBeLeftWithoutSaving(string $page, string $button, string $back): void
    {
        $account = self::createAccount('Livret A', 'livret_a', '2026-01-01');
        self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 1_500_00, '2026-11');
        $line = self::service(BudgetRepository::class)->lines(self::owner())[0];
        $this->logIn();

        $crawler = $this->client->request('GET', strtr($page, ['{account}' => (string) $account, '{category}' => (string) $line->categoryId, '{line}' => (string) $line->id]));
        self::assertResponseIsSuccessful();
        $leave = $crawler->filter('main')->selectButton($button)->first()->ancestors()->first()->filter('a:contains("Annuler")');
        self::assertCount(1, $leave, 'beside its button');
        self::assertSame($back, $leave->attr('href'));

        $this->client->click($leave->link());
        self::assertResponseIsSuccessful();
    }

    /** The first form of the budget: nowhere else to go back to than the wealth page. */
    public function testTheFirstStepOfTheBudgetCanBeLeft(): void
    {
        $this->logIn();
        $crawler = $this->client->request('GET', '/budget');

        self::assertSame('/', $crawler->selectButton('Créer le budget')->ancestors()->first()->filter('a')->attr('href'));
    }

    /** After an error, « Annuler » forgets what was typed: the form of a longer page comes back empty. */
    public function testAFormOfALongerPageComesBackEmpty(): void
    {
        $this->logIn();
        $this->submit('/indicateurs', ['name' => 'Retraite', 'levels' => []], '/indicateurs');
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Retraite', $this->client->getCrawler()->filter('#indicator-name')->attr('value'));

        $crawler = $this->client->clickLink('Annuler');

        self::assertSame('', $crawler->filter('#indicator-name')->attr('value'));
        self::assertSame([], self::service(CustomIndicatorRepository::class)->all(self::owner()));
    }
}
