<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Budget entered through the API (PATCH and DELETE /budget/{month}): only the amounts sent change, the others are those
 * in force, and the whole is saved for the month, all or nothing, with the rules of the Budget page.
 */
final class BudgetApiTest extends ApiTestCase
{
    public function testOnlyTheAmountsSentChangeAndTheMonthKeepsThem(): void
    {
        $token = $this->personalToken(write: true);
        $this->api('PATCH', '/api/v1/budget/2026-11', $token, ['lines' => []]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertArrayHasKey('month', $this->errors(), 'pas encore de foyer');

        $line = self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-10')['line'];
        $this->api('PATCH', '/api/v1/budget/2026-11', $token, ['lines' => [['id' => $line, 'amount_cents' => 120_000]]]);

        self::assertResponseIsSuccessful();
        self::assertSame('2026-11', $this->json()['entered_month']);
        self::assertSame(120_000, $this->lineAmount());
        self::assertSame([['adult' => 1, 'amount_cents' => 200_000]], $this->json()['incomes'], 'revenus d\'octobre gardés');
        self::assertSame('income', $this->json()['split_rule']);

        $this->api('GET', '/api/v1/budget?month=2026-10', $token);
        self::assertSame(100_000, $this->lineAmount(), 'octobre inchangé');

        $this->api('PATCH', '/api/v1/budget/2026-11', $token, ['lines' => [['id' => $line, 'amount_cents' => 0]], 'incomes' => [['adult' => 1, 'amount_cents' => 210_000]]]);
        self::assertSame(0, $this->lineAmount(), 'un montant de 0 vide le poste');
        self::assertSame([['adult' => 1, 'amount_cents' => 210_000]], $this->json()['incomes']);

        $this->api('DELETE', '/api/v1/budget/2026-11', $token);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->api('GET', '/api/v1/budget?month=2026-11', $token);
        self::assertSame('2026-10', $this->json()['entered_month'], 'les montants d\'octobre s\'appliquent de nouveau');
        self::assertSame(100_000, $this->lineAmount());
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function refusedChanges(): iterable
    {
        yield 'poste inconnu' => ['2026-11', ['lines' => [['id' => 999_999, 'amount_cents' => 1]]], 'lines[0][id]'];
        yield 'montant décimal' => ['2026-11', ['lines' => [['id' => 1, 'amount_cents' => 1.5]]], 'lines[0][amount_cents]'];
        yield 'montant négatif' => ['2026-11', ['incomes' => [['adult' => 1, 'amount_cents' => -1]]], 'incomes[0][amount_cents]'];
        yield 'second adulte d\'une personne seule' => ['2026-11', ['incomes' => [['adult' => 2, 'amount_cents' => 1]]], 'incomes[0][adult]'];
        yield 'enfant inconnu' => ['2026-11', ['child_incomes' => [['child' => 1, 'amount_cents' => 1]]], 'child_incomes[0][child]'];
        yield 'champ inattendu' => ['2026-11', ['lines' => [['id' => 1, 'amount_cents' => 1, 'name' => 'Loyer']]], 'lines[0][name]'];
        yield 'pas une liste' => ['2026-11', ['lines' => 'Loyer'], 'lines'];
        yield 'répartition inconnue' => ['2026-11', ['split_rule' => 'half'], 'split_rule'];
        yield 'part démesurée' => ['2026-11', ['first_adult_share_millionths' => 1_000_001], 'first_adult_share_millionths'];
        yield 'mois trop lointain' => ['2027-01', ['lines' => []], 'month'];
        yield 'mois invalide' => ['2026-13', ['lines' => []], 'month'];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('refusedChanges')]
    public function testARefusedChangeSavesNothing(string $month, array $body, string $field): void
    {
        $token = $this->personalToken(write: true);
        self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-10');

        $this->api('PATCH', "/api/v1/budget/$month", $token, $body);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertArrayHasKey($field, $this->errors());
        $this->api('GET', '/api/v1/budget?month=2026-11', $token);
        self::assertSame('2026-10', $this->json()['entered_month'], 'rien enregistré');
    }

    public function testAReadTokenChangesNothing(): void
    {
        $token = $this->personalToken();
        $line = self::createBudget(self::owner(), 'Camille', 'Logement', 'Loyer', 100_000, '2026-11')['line'];

        $this->api('PATCH', '/api/v1/budget/2026-11', $token, ['lines' => [['id' => $line, 'amount_cents' => 1]]]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->api('DELETE', '/api/v1/budget/2026-11', $token);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->api('GET', '/api/v1/budget?month=2026-11', $token);
        self::assertSame(100_000, $this->lineAmount());
    }

    /** @return array<array-key, mixed> */
    private function errors(): array
    {
        $errors = $this->json()['errors'] ?? null;
        self::assertIsArray($errors);

        return $errors;
    }

    /** Amount of the only item of the budget read. */
    private function lineAmount(): mixed
    {
        $categories = $this->json()['categories'] ?? null;
        self::assertIsArray($categories);
        self::assertIsArray($categories[0] ?? null);
        self::assertIsArray($categories[0]['lines'] ?? null);
        self::assertIsArray($categories[0]['lines'][0] ?? null);

        return $categories[0]['lines'][0]['amount_cents'] ?? null;
    }
}
