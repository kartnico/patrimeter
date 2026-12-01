<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Simulation\IncomeLossScenario;
use Patrimeter\Domain\Simulation\IncomePeriod;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Crypto\Aead;
use Patrimeter\Security\Vault\Vault;

/**
 * Income loss scenarios of the Simulation page: everything encrypted with the owner's data key (context tied to the
 * row and to the owner). Left in clear: the number of scenarios. Isolation: each query filters on `user_id`
 * (tests/Architecture/OwnedDataQueriesTest).
 */
final class SimulationScenarioRepository
{
    private const string PLACEHOLDER = 'en-cours';
    /** At most this many scenarios per user. */
    public const int MAX_SCENARIOS = 10;

    public function __construct(
        private readonly Connection $connection,
        private readonly Vault $vault,
    ) {}

    /** @return list<IncomeLossScenario> sorted by name */
    public function all(UserId $owner): array
    {
        $scenarios = array_map(
            fn(array $row): IncomeLossScenario => $this->hydrate($owner, $row),
            $this->connection->fetchAllAssociative('SELECT id, ciphertext FROM simulation_scenarios WHERE user_id = ? ORDER BY id', [$owner->value]),
        );
        usort($scenarios, static fn(IncomeLossScenario $a, IncomeLossScenario $b): int => [mb_strtolower($a->name), $a->id] <=> [mb_strtolower($b->name), $b->id]);

        return $scenarios;
    }

    public function find(UserId $owner, int $id): ?IncomeLossScenario
    {
        $row = $this->connection->fetchAssociative('SELECT id, ciphertext FROM simulation_scenarios WHERE user_id = ? AND id = ?', [$owner->value, $id]);

        return $row === false ? null : $this->hydrate($owner, $row);
    }

    public function count(UserId $owner): int
    {
        return Row::int(['n' => $this->connection->fetchOne('SELECT COUNT(*) FROM simulation_scenarios WHERE user_id = ?', [$owner->value])], 'n');
    }

    /** @return int identifier of the scenario added */
    public function create(UserId $owner, IncomeLossScenario $scenario): int
    {
        return $this->connection->transactional(function () use ($owner, $scenario): int {
            // The identifier is part of the ciphertext's context: the row is reserved first.
            $this->connection->executeStatement('INSERT INTO simulation_scenarios (user_id, ciphertext) VALUES (?, ?)', [$owner->value, self::PLACEHOLDER]);
            $id = (int) $this->connection->lastInsertId();
            $this->store($owner, $scenario->withId($id));

            return $id;
        });
    }

    public function update(UserId $owner, IncomeLossScenario $scenario): void
    {
        $this->store($owner, $scenario);
    }

    public function delete(UserId $owner, int $id): void
    {
        $this->connection->executeStatement('DELETE FROM simulation_scenarios WHERE id = ? AND user_id = ?', [$id, $owner->value]);
    }

    /** Encrypts all the owner's rows again: the current key is already open, $newKey replaces it. */
    public function reencryptAll(UserId $owner, #[\SensitiveParameter] string $newKey): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, ciphertext FROM simulation_scenarios WHERE user_id = ?', [$owner->value]) as $row) {
            $id = Row::int($row, 'id');
            $plain = Aead::open($this->vault->key($owner), Row::string($row, 'ciphertext'), self::context($owner, $id));
            $this->connection->executeStatement(
                'UPDATE simulation_scenarios SET ciphertext = ? WHERE id = ? AND user_id = ?',
                [Aead::seal($newKey, $plain, self::context($owner, $id)), $id, $owner->value],
            );
        }
    }

    /**
     * Scenario as kept in the export file and in the ciphertext.
     *
     * @return array{name: string, adult: int, periods: list<array{monthly_cents: int, months: int}>, after_cents: int, pause_savings: bool, wants_cut_percent: int}
     */
    public static function payload(IncomeLossScenario $scenario): array
    {
        return [
            'name' => $scenario->name,
            'adult' => $scenario->adult,
            'periods' => array_map(static fn(IncomePeriod $period): array => ['monthly_cents' => $period->monthlyCents, 'months' => $period->months], $scenario->periods),
            'after_cents' => $scenario->afterCents,
            'pause_savings' => $scenario->pauseSavings,
            'wants_cut_percent' => $scenario->wantsCutPercent,
        ];
    }

    /**
     * Scenario read back from a payload (ciphertext or export file).
     *
     * @param array<mixed> $payload
     *
     * @throws \InvalidArgumentException|\UnexpectedValueException an invalid payload
     */
    public static function fromPayload(int $id, array $payload): IncomeLossScenario
    {
        /** @var array<string, mixed> $payload a JSON object (a list has no named field: refused by Row) */
        $periods = [];
        foreach (is_array($payload['periods'] ?? null) ? $payload['periods'] : [] as $period) {
            if (!is_array($period)) {
                throw new \UnexpectedValueException('Période invalide.');
            }
            /** @var array<string, mixed> $period */
            $periods[] = new IncomePeriod(Row::int($period, 'monthly_cents'), Row::int($period, 'months'));
        }
        $pause = $payload['pause_savings'] ?? null;
        if (!is_bool($pause)) {
            throw new \UnexpectedValueException('Choix de l\'épargne invalide.');
        }

        return new IncomeLossScenario(
            $id,
            Row::string($payload, 'name'),
            Row::int($payload, 'adult'),
            $periods,
            Row::int($payload, 'after_cents'),
            $pause,
            Row::int($payload, 'wants_cut_percent'),
        );
    }

    private function store(UserId $owner, IncomeLossScenario $scenario): void
    {
        $sealed = Aead::seal($this->vault->key($owner), json_encode(self::payload($scenario), JSON_THROW_ON_ERROR), self::context($owner, $scenario->id));
        $this->connection->executeStatement('UPDATE simulation_scenarios SET ciphertext = ? WHERE id = ? AND user_id = ?', [$sealed, $scenario->id, $owner->value]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(UserId $owner, array $row): IncomeLossScenario
    {
        $id = Row::int($row, 'id');
        $payload = json_decode(Aead::open($this->vault->key($owner), Row::string($row, 'ciphertext'), self::context($owner, $id)), true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) {
            throw new \UnexpectedValueException('Scénario déchiffré invalide.');
        }

        return self::fromPayload($id, $payload);
    }

    private static function context(UserId $owner, int $id): string
    {
        return "simulation_scenarios:$id:{$owner->value}:1";
    }
}
