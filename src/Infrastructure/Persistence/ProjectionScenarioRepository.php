<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Projection\OneOffEvent;
use Patrimeter\Domain\Projection\Pension;
use Patrimeter\Domain\Projection\ProjectionAssumptions;
use Patrimeter\Domain\Projection\ProjectionScenario;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Crypto\Aead;
use Patrimeter\Security\Vault\Vault;

/**
 * Sets of long-term assumptions (Simulation › Long term): everything encrypted with the owner's data key (context tied
 * to the row and to the owner). Left in clear: the number of sets. Isolation: each query filters on `user_id`
 * (tests/Architecture/OwnedDataQueriesTest).
 */
final class ProjectionScenarioRepository
{
    private const string PLACEHOLDER = 'en-cours';
    /** At most this many sets per user. */
    public const int MAX_SCENARIOS = 10;

    public function __construct(
        private readonly Connection $connection,
        private readonly Vault $vault,
    ) {}

    /** @return list<ProjectionScenario> sorted by name */
    public function all(UserId $owner): array
    {
        $scenarios = array_map(
            fn(array $row): ProjectionScenario => $this->hydrate($owner, $row),
            $this->connection->fetchAllAssociative('SELECT id, ciphertext FROM projection_scenarios WHERE user_id = ? ORDER BY id', [$owner->value]),
        );
        usort($scenarios, static fn(ProjectionScenario $a, ProjectionScenario $b): int => [mb_strtolower($a->name), $a->id] <=> [mb_strtolower($b->name), $b->id]);

        return $scenarios;
    }

    public function find(UserId $owner, int $id): ?ProjectionScenario
    {
        $row = $this->connection->fetchAssociative('SELECT id, ciphertext FROM projection_scenarios WHERE user_id = ? AND id = ?', [$owner->value, $id]);

        return $row === false ? null : $this->hydrate($owner, $row);
    }

    /** The set saved last (created or changed), or null without any. */
    public function lastSaved(UserId $owner): ?ProjectionScenario
    {
        $row = $this->connection->fetchAssociative('SELECT id, ciphertext FROM projection_scenarios WHERE user_id = ? ORDER BY revision DESC, id DESC LIMIT 1', [$owner->value]);

        return $row === false ? null : $this->hydrate($owner, $row);
    }

    public function count(UserId $owner): int
    {
        return Row::int(['n' => $this->connection->fetchOne('SELECT COUNT(*) FROM projection_scenarios WHERE user_id = ?', [$owner->value])], 'n');
    }

    /** @return int identifier of the set added */
    public function create(UserId $owner, ProjectionScenario $scenario): int
    {
        return $this->connection->transactional(function () use ($owner, $scenario): int {
            // The identifier is part of the ciphertext's context: the row is reserved first.
            $this->connection->executeStatement('INSERT INTO projection_scenarios (user_id, ciphertext) VALUES (?, ?)', [$owner->value, self::PLACEHOLDER]);
            $id = (int) $this->connection->lastInsertId();
            $this->store($owner, $scenario->withId($id));

            return $id;
        });
    }

    public function update(UserId $owner, ProjectionScenario $scenario): void
    {
        $this->store($owner, $scenario);
    }

    public function delete(UserId $owner, int $id): void
    {
        $this->connection->executeStatement('DELETE FROM projection_scenarios WHERE id = ? AND user_id = ?', [$id, $owner->value]);
    }

    /** Encrypts all the owner's rows again: the current key is already open, $newKey replaces it. */
    public function reencryptAll(UserId $owner, #[\SensitiveParameter] string $newKey): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, ciphertext FROM projection_scenarios WHERE user_id = ?', [$owner->value]) as $row) {
            $id = Row::int($row, 'id');
            $plain = Aead::open($this->vault->key($owner), Row::string($row, 'ciphertext'), self::context($owner, $id));
            $this->connection->executeStatement(
                'UPDATE projection_scenarios SET ciphertext = ? WHERE id = ? AND user_id = ?',
                [Aead::seal($newKey, $plain, self::context($owner, $id)), $id, $owner->value],
            );
        }
    }

    /**
     * Set as kept in the export file and in the ciphertext; rates in basis points.
     *
     * @return array{name: string, horizon_years: int, monthly_saving_cents: int, returns_bps: array<string, int>, inflation_bps: int, withdrawal_rate_bps: int, pensions: list<array{adult: int, age: int, monthly_cents: int}>, events: list<array{name: string, year: int, amount_cents: int, level: string}>}
     */
    public static function payload(ProjectionScenario $scenario): array
    {
        $assumptions = $scenario->assumptions;
        $returns = [];
        foreach (ProjectionAssumptions::levels() as $level) {
            $returns[$level->value] = $assumptions->return($level);
        }

        return [
            'name' => $scenario->name,
            'horizon_years' => $assumptions->horizon,
            'monthly_saving_cents' => $assumptions->monthlySaving,
            'returns_bps' => $returns,
            'inflation_bps' => $assumptions->inflation,
            'withdrawal_rate_bps' => $assumptions->withdrawalRate,
            'pensions' => array_map(static fn(Pension $pension): array => ['adult' => $pension->adult, 'age' => $pension->age, 'monthly_cents' => $pension->monthlyCents], $assumptions->pensions),
            'events' => array_map(static fn(OneOffEvent $event): array => ['name' => $event->name, 'year' => $event->year, 'amount_cents' => $event->amountCents, 'level' => $event->level->value], $assumptions->events),
        ];
    }

    /**
     * Set read back from a payload (ciphertext or export file).
     *
     * @param array<mixed> $payload
     *
     * @throws \InvalidArgumentException|\UnexpectedValueException an invalid payload
     */
    public static function fromPayload(int $id, array $payload): ProjectionScenario
    {
        /** @var array<string, mixed> $payload a JSON object (a list has no named field: refused by Row) */
        $returns = [];
        /** @var array<array-key, mixed> $given */
        $given = is_array($payload['returns_bps'] ?? null) ? $payload['returns_bps'] : [];
        foreach (ProjectionAssumptions::levels() as $level) {
            $return = $given[$level->value] ?? 0;
            if (!is_int($return)) {
                throw new \UnexpectedValueException('Rendement invalide.');
            }
            $returns[$level->value] = $return;
        }
        $pensions = [];
        foreach (self::rows($payload['pensions'] ?? []) as $pension) {
            $pensions[] = new Pension(Row::int($pension, 'adult'), Row::int($pension, 'age'), Row::int($pension, 'monthly_cents'));
        }
        $events = [];
        foreach (self::rows($payload['events'] ?? []) as $event) {
            $level = Level::tryFrom(Row::string($event, 'level')) ?? throw new \UnexpectedValueException('Niveau invalide.');
            $events[] = new OneOffEvent(Row::string($event, 'name'), Row::int($event, 'year'), Row::int($event, 'amount_cents'), $level);
        }

        return new ProjectionScenario($id, Row::string($payload, 'name'), new ProjectionAssumptions(
            Row::int($payload, 'horizon_years'),
            Row::int($payload, 'monthly_saving_cents'),
            $returns,
            Row::int($payload, 'inflation_bps'),
            Row::int($payload, 'withdrawal_rate_bps'),
            $pensions,
            $events,
        ));
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \UnexpectedValueException('Liste invalide.');
        }
        $rows = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                throw new \UnexpectedValueException('Élément invalide.');
            }
            /** @var array<string, mixed> $row */
            $rows[] = $row;
        }

        return $rows;
    }

    private function store(UserId $owner, ProjectionScenario $scenario): void
    {
        $sealed = Aead::seal($this->vault->key($owner), json_encode(self::payload($scenario), JSON_THROW_ON_ERROR), self::context($owner, $scenario->id));
        // Each save comes after all the others of the owner: the one saved last is found by its revision.
        $this->connection->executeStatement(
            'UPDATE projection_scenarios SET ciphertext = ?, revision = (SELECT COALESCE(MAX(revision), 0) + 1 FROM projection_scenarios WHERE user_id = ?) WHERE id = ? AND user_id = ?',
            [$sealed, $owner->value, $scenario->id, $owner->value],
        );
    }

    /** @param array<string, mixed> $row */
    private function hydrate(UserId $owner, array $row): ProjectionScenario
    {
        $id = Row::int($row, 'id');
        $payload = json_decode(Aead::open($this->vault->key($owner), Row::string($row, 'ciphertext'), self::context($owner, $id)), true, 6, JSON_THROW_ON_ERROR);
        if (!is_array($payload)) {
            throw new \UnexpectedValueException('Hypothèses déchiffrées invalides.');
        }

        return self::fromPayload($id, $payload);
    }

    private static function context(UserId $owner, int $id): string
    {
        return "projection_scenarios:$id:{$owner->value}:1";
    }
}
