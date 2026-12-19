<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Simulation\CreditScenario;
use Patrimeter\Domain\Simulation\Purchase;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Crypto\Aead;
use Patrimeter\Security\Vault\Vault;

/**
 * Purchases on credit kept by the user (Simulation › Crédit): everything encrypted with the owner's data key (context
 * tied to the row and to the owner). Left in clear: the number of scenarios. Isolation: each query filters on
 * `user_id` (tests/Architecture/OwnedDataQueriesTest).
 */
final class CreditScenarioRepository
{
    private const string PLACEHOLDER = 'en-cours';
    /** At most this many scenarios per user. */
    public const int MAX_SCENARIOS = 10;

    public function __construct(
        private readonly Connection $connection,
        private readonly Vault $vault,
    ) {}

    /** @return list<CreditScenario> sorted by name */
    public function all(UserId $owner): array
    {
        $scenarios = array_map(
            fn(array $row): CreditScenario => $this->hydrate($owner, $row),
            $this->connection->fetchAllAssociative('SELECT id, ciphertext FROM credit_scenarios WHERE user_id = ? ORDER BY id', [$owner->value]),
        );
        usort($scenarios, static fn(CreditScenario $a, CreditScenario $b): int => [mb_strtolower($a->name), $a->id] <=> [mb_strtolower($b->name), $b->id]);

        return $scenarios;
    }

    public function find(UserId $owner, int $id): ?CreditScenario
    {
        $row = $this->connection->fetchAssociative('SELECT id, ciphertext FROM credit_scenarios WHERE user_id = ? AND id = ?', [$owner->value, $id]);

        return $row === false ? null : $this->hydrate($owner, $row);
    }

    public function count(UserId $owner): int
    {
        return Row::int(['n' => $this->connection->fetchOne('SELECT COUNT(*) FROM credit_scenarios WHERE user_id = ?', [$owner->value])], 'n');
    }

    /** @return int identifier of the scenario added */
    public function create(UserId $owner, CreditScenario $scenario): int
    {
        return $this->connection->transactional(function () use ($owner, $scenario): int {
            // The identifier is part of the ciphertext's context: the row is reserved first.
            $this->connection->executeStatement('INSERT INTO credit_scenarios (user_id, ciphertext) VALUES (?, ?)', [$owner->value, self::PLACEHOLDER]);
            $id = (int) $this->connection->lastInsertId();
            $this->store($owner, $scenario->withId($id));

            return $id;
        });
    }

    public function update(UserId $owner, CreditScenario $scenario): void
    {
        $this->store($owner, $scenario);
    }

    public function delete(UserId $owner, int $id): void
    {
        $this->connection->executeStatement('DELETE FROM credit_scenarios WHERE id = ? AND user_id = ?', [$id, $owner->value]);
    }

    /** Encrypts all the owner's rows again: the current key is already open, $newKey replaces it. */
    public function reencryptAll(UserId $owner, #[\SensitiveParameter] string $newKey): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, ciphertext FROM credit_scenarios WHERE user_id = ?', [$owner->value]) as $row) {
            $id = Row::int($row, 'id');
            $plain = Aead::open($this->vault->key($owner), Row::string($row, 'ciphertext'), self::context($owner, $id));
            $this->connection->executeStatement(
                'UPDATE credit_scenarios SET ciphertext = ? WHERE id = ? AND user_id = ?',
                [Aead::seal($newKey, $plain, self::context($owner, $id)), $id, $owner->value],
            );
        }
    }

    /**
     * Scenario as kept in the export file and in the ciphertext; amounts in cents, rates in basis points, no value
     * change when the thing is not counted in the net worth.
     *
     * @return array{name: string, price_cents: int, down_payment_cents: int, months: int, rate_bps: int, value_change_bps: ?int}
     */
    public static function payload(CreditScenario $scenario): array
    {
        $purchase = $scenario->purchase;

        return [
            'name' => $scenario->name,
            'price_cents' => $purchase->price,
            'down_payment_cents' => $purchase->downPayment,
            'months' => $purchase->credit->months,
            'rate_bps' => $purchase->credit->rate,
            'value_change_bps' => $purchase->valueChange,
        ];
    }

    /**
     * Scenario read back from a payload (ciphertext or export file).
     *
     * @param array<mixed> $payload
     *
     * @throws \InvalidArgumentException|\UnexpectedValueException an invalid payload
     */
    public static function fromPayload(int $id, array $payload): CreditScenario
    {
        /** @var array<string, mixed> $payload a JSON object (a list has no named field: refused by Row) */
        $change = $payload['value_change_bps'] ?? null;
        if ($change !== null && !is_int($change)) {
            throw new \UnexpectedValueException('Évolution de la valeur invalide.');
        }

        return new CreditScenario($id, Row::string($payload, 'name'), new Purchase(
            Row::int($payload, 'price_cents'),
            Row::int($payload, 'down_payment_cents'),
            Row::int($payload, 'months'),
            Row::int($payload, 'rate_bps'),
            $change,
        ));
    }

    private function store(UserId $owner, CreditScenario $scenario): void
    {
        $sealed = Aead::seal($this->vault->key($owner), json_encode(self::payload($scenario), JSON_THROW_ON_ERROR), self::context($owner, $scenario->id));
        $this->connection->executeStatement('UPDATE credit_scenarios SET ciphertext = ? WHERE id = ? AND user_id = ?', [$sealed, $scenario->id, $owner->value]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(UserId $owner, array $row): CreditScenario
    {
        $id = Row::int($row, 'id');
        $payload = json_decode(Aead::open($this->vault->key($owner), Row::string($row, 'ciphertext'), self::context($owner, $id)), true, 3, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) {
            throw new \UnexpectedValueException('Scénario de crédit déchiffré invalide.');
        }

        return self::fromPayload($id, $payload);
    }

    private static function context(UserId $owner, int $id): string
    {
        return "credit_scenarios:$id:{$owner->value}:1";
    }
}
