<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * Person of the household whose net worth the Patrimoine page shows (Holder): the one asked for by the "personne"
 * parameter ("foyer": the whole household), kept in the session for the next pages; otherwise the one kept;
 * otherwise the whole household. Offered from two people in the household (Budget › Foyer).
 */
final class PersonSelection
{
    public const string QUERY = 'personne';
    public const string HOUSEHOLD = 'foyer';
    private const string SESSION = 'patrimeter_person';

    public function __construct(private readonly BudgetRepository $budgets) {}

    /**
     * @return array{person: ?string, household: ?Household, choices: list<array{key: string, name: ?string, current: bool}>}
     *               person: key of the person chosen (Holder::people()), null for the whole household; choices: the
     *               whole household (no name) then each person, empty under two people
     */
    public function resolve(Request $request, UserId $owner): array
    {
        $household = $this->budgets->household($owner);
        $people = $household === null ? [] : Holder::people($household);
        if (count($people) < 2) {
            return ['person' => null, 'household' => $household, 'choices' => []];
        }
        $session = $request->hasSession() ? $request->getSession() : null;
        $asked = $request->query->getString(self::QUERY);
        if ($asked === self::HOUSEHOLD || isset($people[$asked])) {
            $session?->set(self::SESSION, $asked);
            $key = $asked;
        } else {
            $key = self::kept($session?->get(self::SESSION), $people);
        }
        $choices = [['key' => self::HOUSEHOLD, 'name' => null, 'current' => $key === self::HOUSEHOLD]];
        foreach ($people as $person => $name) {
            $choices[] = ['key' => $person, 'name' => $name, 'current' => $key === $person];
        }

        return ['person' => $key === self::HOUSEHOLD ? null : $key, 'household' => $household, 'choices' => $choices];
    }

    /** @param array<string, string> $people */
    private static function kept(mixed $value, array $people): string
    {
        return is_string($value) && isset($people[$value]) ? $value : self::HOUSEHOLD;
    }
}
