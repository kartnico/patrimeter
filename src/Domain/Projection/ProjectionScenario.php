<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Projection;

/** Set of long-term assumptions saved by the user under a name (Simulation › Long term). */
final class ProjectionScenario
{
    public const int NAME_MAX = 60;

    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ProjectionAssumptions $assumptions,
    ) {
        if (!self::isValidName($name)) {
            throw new \InvalidArgumentException('Nom d\'hypothèses invalide.');
        }
    }

    public static function isValidName(string $name): bool
    {
        $length = mb_strlen($name);

        return $length >= 1 && $length <= self::NAME_MAX && preg_match('/[\x00-\x1F\x7F]/u', $name) !== 1;
    }

    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->assumptions);
    }
}
