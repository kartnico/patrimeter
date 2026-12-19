<?php

declare(strict_types=1);

namespace Patrimeter\Domain\Simulation;

/** A purchase on credit the user keeps under a name (Simulation › Crédit), to see it again or change it later. */
final class CreditScenario
{
    public const string NAME_PATTERN = '/\A[^\p{Cc}]{1,60}\z/u';

    public function __construct(
        /** 0 until it is saved. */
        public readonly int $id,
        public readonly string $name,
        public readonly Purchase $purchase,
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1 || trim($name) === '') {
            throw new \InvalidArgumentException('Nom de scénario invalide.');
        }
    }

    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->purchase);
    }
}
