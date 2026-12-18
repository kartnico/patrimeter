<?php

declare(strict_types=1);

namespace Patrimeter\Application\Payload;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Budget\JointAccount;
use Patrimeter\Domain\Budget\MonthlyBudget;
use Patrimeter\Domain\Budget\SplitRule;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Changes to the budget of a month: each list holds {key, amount_cents} items, the key being the item (id), the adult
 * (1 or 2) or the child of working age (child). Whatever is not sent keeps its amount in force. The numbers are
 * declared mixed, as in StatementPayload: Type('integer') refuses a decimal instead of it being silently truncated.
 */
final class BudgetPayload
{
    public function __construct(
        #[Assert\Type('list', message: 'Liste attendue.')]
        #[Assert\All([new Assert\Collection(
            fields: [
                'id' => [new Assert\NotNull(message: 'Poste attendu.'), new Assert\Type('integer', message: 'Poste attendu.'), new Assert\Positive(message: 'Poste attendu.')],
                'amount_cents' => [new Assert\NotNull(message: 'Montant en centimes attendu.'), new Assert\Type('integer', message: 'Montant en centimes attendu.'), new Assert\Range(min: 0, max: MonthlyBudget::MAX_CENTS, notInRangeMessage: 'Montant de 0 à 9 999 999 999 centimes.')],
            ],
            extraFieldsMessage: 'Champ inattendu.',
            missingFieldsMessage: 'Champ manquant.',
        )])]
        #[Assert\Count(max: 1000, maxMessage: 'Liste trop longue.')]
        public readonly mixed $lines = null,
        #[Assert\Type('list', message: 'Liste attendue.')]
        #[Assert\All([new Assert\Collection(
            fields: [
                'adult' => [new Assert\NotNull(message: 'Adulte 1 ou 2 attendu.'), new Assert\Type('integer', message: 'Adulte 1 ou 2 attendu.'), new Assert\Range(min: 1, max: 2, notInRangeMessage: 'Adulte 1 ou 2 attendu.')],
                'amount_cents' => [new Assert\NotNull(message: 'Montant en centimes attendu.'), new Assert\Type('integer', message: 'Montant en centimes attendu.'), new Assert\Range(min: 0, max: MonthlyBudget::MAX_CENTS, notInRangeMessage: 'Montant de 0 à 9 999 999 999 centimes.')],
            ],
            extraFieldsMessage: 'Champ inattendu.',
            missingFieldsMessage: 'Champ manquant.',
        )])]
        #[Assert\Count(max: 2, maxMessage: 'Liste trop longue.')]
        public readonly mixed $incomes = null,
        #[Assert\Type('list', message: 'Liste attendue.')]
        #[Assert\All([new Assert\Collection(
            fields: [
                'child' => [new Assert\NotNull(message: 'Enfant attendu.'), new Assert\Type('integer', message: 'Enfant attendu.'), new Assert\Positive(message: 'Enfant attendu.')],
                'amount_cents' => [new Assert\NotNull(message: 'Montant en centimes attendu.'), new Assert\Type('integer', message: 'Montant en centimes attendu.'), new Assert\Range(min: 0, max: MonthlyBudget::MAX_CENTS, notInRangeMessage: 'Montant de 0 à 9 999 999 999 centimes.')],
            ],
            extraFieldsMessage: 'Champ inattendu.',
            missingFieldsMessage: 'Champ manquant.',
        )])]
        #[Assert\Count(max: Household::MAX_CHILDREN, maxMessage: 'Liste trop longue.')]
        public readonly mixed $child_incomes = null,
        #[Assert\Choice(callback: [SplitRule::class, 'values'], message: 'Répartition : income ou fixed.')]
        public readonly ?string $split_rule = null,
        #[Assert\Type('integer', message: 'Part en millionièmes attendue, de 0 à 1 000 000.')]
        #[Assert\Range(min: 0, max: JointAccount::FULL, notInRangeMessage: 'Part en millionièmes attendue, de 0 à 1 000 000.')]
        public readonly mixed $first_adult_share_millionths = null,
    ) {}

    /**
     * Changes of a list, once validated: key => amount in cents, and the position of each key in the list.
     *
     * @return array{array<int, int>, array<int, int>} amounts by key, positions by key
     */
    public static function changes(mixed $items, string $key): array
    {
        $amounts = [];
        $positions = [];
        foreach (array_values(array_filter(is_array($items) ? $items : [], is_array(...))) as $position => $item) {
            if (isset($item[$key], $item['amount_cents']) && is_int($item[$key]) && is_int($item['amount_cents'])) {
                $amounts[$item[$key]] = $item['amount_cents'];
                $positions[$item[$key]] = $position;
            }
        }

        return [$amounts, $positions];
    }
}
