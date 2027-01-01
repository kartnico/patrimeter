<?php

declare(strict_types=1);

namespace Patrimeter\Application;

use Doctrine\DBAL\Connection;
use Patrimeter\Application\Budget\HouseholdBudget;
use Patrimeter\Application\Demo\DemoPortfolio;
use Patrimeter\Application\Welcome\BeginnerQuestions;
use Patrimeter\Domain\Budget\BudgetCategory;
use Patrimeter\Domain\Budget\BudgetLine;
use Patrimeter\Http\LocalePreference;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\AccountTypeRepository;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\SavingsGoalRepository;
use Patrimeter\Security\User;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Names that Patrimeter gave itself to a user's data: suggested budget, accounts named after their type, example data of the
 * demonstration. Written in the language of that day, they follow the one chosen since (LocaleController), so that no page
 * mixes two languages. A name that is not exactly one of them is the user's own: it never changes.
 *
 * @phpstan-type Pair array{string, string}
 */
final class GivenNames
{
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly BudgetRepository $budgets,
        private readonly SavingsGoalRepository $goals,
        private readonly AccountTypeRepository $types,
        private readonly TranslatorInterface $translator,
        private readonly Connection $connection,
    ) {}

    /** Puts these names in the language given (vault unlocked). */
    public function translate(User $user, string $locale): void
    {
        $example = $user->isDemo() ? DemoPortfolio::names() : ['accounts' => [], 'budget' => [], 'goals' => []];
        $this->connection->transactional(function () use ($user, $locale, $example): void {
            $names = self::dictionary([...$example['accounts'], ...$this->pairs(BeginnerQuestions::accountNames()), ...$this->typeNames()], $locale);
            foreach ($this->accounts->all($user->id) as $account) {
                $name = self::accountName($account->name, $names);
                if ($name !== null) {
                    $this->accounts->rename($user->id, $account->id, $name);
                }
            }
            $names = self::dictionary([...$example['budget'], ...$this->pairs(HouseholdBudget::suggestedNames())], $locale);
            foreach ($this->budgets->categories($user->id) as $category) {
                if (isset($names[$category->name])) {
                    $this->budgets->updateCategory($user->id, new BudgetCategory($category->id, $names[$category->name], $category->group, $category->adult));
                }
            }
            foreach ($this->budgets->lines($user->id) as $line) {
                if (isset($names[$line->name])) {
                    $this->budgets->updateLine($user->id, new BudgetLine($line->id, $line->categoryId, $names[$line->name], $line->childId, $line->accountId));
                }
            }
            $names = self::dictionary([...$example['goals'], ...$this->pairs([t('Indépendance financière')])], $locale);
            foreach ($this->goals->all($user->id) as $goal) {
                if (isset($names[$goal->name])) {
                    $this->goals->update($user->id, $goal->withName($names[$goal->name]));
                }
            }
        });
    }

    /**
     * Name of an account in the language chosen, with its number or the person who holds it if it has one (NewAccountNames);
     * null for a name of the user's own.
     *
     * @param array<string, string> $names dictionary of the names given by Patrimeter
     */
    private static function accountName(string $name, array $names): ?string
    {
        if (isset($names[$name])) {
            return $names[$name];
        }
        $held = explode(NewAccountNames::HELD_BY, $name, 2);
        if (isset($held[1], $names[$held[0]])) {
            return $names[$held[0]] . NewAccountNames::HELD_BY . $held[1];
        }

        return preg_match('/^(.+)( (?:[2-9]|[1-9]\d))$/u', $name, $parts) === 1 && isset($names[$parts[1]])
            ? AccountKind::nameOf($names[$parts[1]]) . $parts[2]
            : null;
    }

    /** @return list<Pair> names of the accounts created without one: the label of their type, in full (welcome pages) or not (NewAccountNames) */
    private function typeNames(): array
    {
        $labels = $this->pairs(array_map(static fn(array $type): TranslatableMessage => new TranslatableMessage($type['label'], [], 'account_types'), $this->types->all()));

        return [...$labels, ...array_map(static fn(array $pair): array => [AccountKind::nameOf($pair[0]), AccountKind::nameOf($pair[1])], $labels)];
    }

    /**
     * @param list<TranslatableMessage> $names
     *
     * @return list<Pair> each name in French, then in English
     */
    private function pairs(array $names): array
    {
        return array_map(fn(TranslatableMessage $name): array => [
            $name->trans($this->translator, LocalePreference::FRENCH),
            $name->trans($this->translator, LocalePreference::ENGLISH),
        ], $names);
    }

    /**
     * Name in the other language => name in this one, for those that differ; of two translations, the first pair wins.
     *
     * @param list<Pair> $pairs
     *
     * @return array<string, string>
     */
    private static function dictionary(array $pairs, string $locale): array
    {
        $names = [];
        foreach ($pairs as [$french, $english]) {
            [$other, $own] = $locale === LocalePreference::ENGLISH ? [$french, $english] : [$english, $french];
            $names[$other] ??= $own;
        }

        return array_filter($names, static fn(string $own, string $other): bool => $own !== $other, ARRAY_FILTER_USE_BOTH);
    }
}
