<?php

declare(strict_types=1);

namespace Patrimeter\Application\Welcome;

use Patrimeter\Domain\AmountRange;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\Money;
use Patrimeter\Domain\UserId;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Simple questions for beginners (welcome page): one question per account type, in everyday words, answered by "no",
 * by a range of amounts or by an exact amount; from two people in the household, by each of them, and in common for a
 * couple. The answers create the first accounts through StarterAccounts (balances flagged "to refine"). A question
 * describes what the user may already hold, never what they should open.
 */
final class BeginnerQuestions
{
    /** Answer for an exact amount (typed in the field of the question). */
    public const string EXACT = 'exact';

    /**
     * Questions in order: account type code => [question, why it is asked (the level of the pyramid), name of the
     * account created, home scale].
     */
    private const array QUESTIONS = [
        'compte_courant' => [
            'Avez-vous un compte courant ? Environ combien dessus aujourd\'hui ?',
            'Le compte courant fait partie de votre épargne de précaution : c\'est de l\'argent disponible tout de suite.',
            'Compte courant',
            false,
        ],
        'livret_a' => [
            'Avez-vous de l\'argent de côté, disponible tout de suite (Livret A, LDDS, LEP…) ?',
            'Les livrets forment votre épargne de précaution : de l\'argent disponible tout de suite, sans risque de perte.',
            'Livrets',
            false,
        ],
        'fonds_euros' => [
            'Avez-vous une assurance vie en fonds euros ?',
            'Le fonds euros d\'une assurance vie a son propre niveau : un capital garanti, disponible en quelques jours.',
            'Assurance vie',
            false,
        ],
        'cto' => [
            'Avez-vous des placements en bourse (actions, PEA, compte-titres, unités de compte) ?',
            'Les placements en bourse forment le niveau des actions : leur valeur suit les marchés, à la hausse comme à la baisse.',
            'Placements en bourse',
            false,
        ],
        'residence_principale' => [
            'Êtes-vous propriétaire de votre logement ? Combien vaut-il environ ?',
            'La résidence principale a son propre niveau. Vous l\'avez achetée à plusieurs ? Vous indiquerez votre part ensuite, dans Biens immobiliers.',
            'Résidence principale',
            true,
        ],
        'credit_immo_rp' => [
            'Reste-t-il un crédit sur ce logement ? Environ combien à rembourser ?',
            'Ce qu\'il reste à rembourser est déduit de la valeur du logement.',
            'Crédit immobilier',
            true,
        ],
        'credit_conso' => [
            'Avez-vous un autre crédit en cours (voiture, travaux, consommation) ? Environ combien reste-t-il à rembourser ?',
            'Un crédit à la consommation est déduit de l\'épargne de précaution.',
            'Crédit',
            false,
        ],
    ];

    /** Debts and the home are the adults'. */
    private const array ADULTS_ONLY = ['residence_principale', 'credit_immo_rp', 'credit_conso'];

    public function __construct(
        private readonly StarterAccounts $starters,
        private readonly TranslatorInterface $translator,
    ) {}

    /**
     * The questions, in order; who answers each one: a first name by key (Holder), null for the couple, or nobody in
     * particular (empty) under two people in the household.
     *
     * @return list<array{code: string, question: string, why: string, ranges: list<AmountRange>, people: array<string, ?string>}>
     */
    public function questions(UserId $owner): array
    {
        $owners = $this->starters->holders($owner);
        $questions = [];
        foreach (self::QUESTIONS as $code => [$question, $why, , $home]) {
            $questions[] = [
                'code' => $code, 'question' => $question, 'why' => $why,
                'ranges' => $home ? AmountRange::home() : AmountRange::savings(),
                'people' => self::people($code, $owners),
            ];
        }

        return $questions;
    }

    /**
     * Each person first, then the couple: an account is most often of one of them.
     *
     * @param array<string, ?string> $owners
     *
     * @return array<string, ?string>
     */
    private static function people(string $code, array $owners): array
    {
        $people = array_filter($owners, static fn(string $key): bool => Holder::of($key)?->child() === null, ARRAY_FILTER_USE_KEY);
        $couple = array_intersect_key($people, [Holder::COUPLE => true]);
        $adults = array_diff_key($people, $couple);

        // The home and its loan: the couple first. One adult only: nobody else to ask for.
        return match (true) {
            !in_array($code, self::ADULTS_ONLY, true) => $adults + $couple + $owners,
            $couple === [] => [],
            default => $couple + $adults,
        };
    }

    /** @return list<TranslatableMessage> names of the accounts created, one per question */
    public static function accountNames(): array
    {
        return array_map(static fn(array $question): TranslatableMessage => new TranslatableMessage($question[2]), array_values(self::QUESTIONS));
    }

    /**
     * Creates the accounts answered (all or none).
     *
     * @param array<array-key, mixed> $answers type code => "" (no), a range key or EXACT; by person if there are several
     * @param array<array-key, mixed> $amounts type code => exact amount typed; by person if there are several
     *
     * @return array{created: int, errors: array<string, string>} errors by type code, then ".person" (nothing created then)
     */
    public function answer(UserId $owner, array $answers, array $amounts, string $locale): array
    {
        $owners = $this->starters->holders($owner);
        $rows = [];
        $errors = [];
        foreach (self::QUESTIONS as $code => [, , $name, $home]) {
            $given = $this->translator->trans($name, [], 'messages', $locale);
            $rank = 0;
            $people = array_keys(self::people($code, $owners));
            foreach ($people === [] ? [''] : $people as $person) {
                try {
                    $amount = self::amount(self::text($answers, $code, $person), self::text($amounts, $code, $person), $home, $locale);
                } catch (\InvalidArgumentException $e) {
                    $errors[$person === '' ? $code : "$code.$person"] = $e->getMessage();
                    continue;
                }
                if ($amount !== null) {
                    $rows[++$rank === 1 ? $code : "$code.$rank"] = ['name' => $given, 'given' => $given, 'amount' => $amount, 'holder' => $person];
                }
            }
        }
        if ($errors !== []) {
            return ['created' => 0, 'errors' => $errors];
        }

        return $this->starters->create($owner, $rows, $locale);
    }

    /**
     * Amount of an answer, as typed in this language; null for "no".
     *
     * @throws \InvalidArgumentException with the sentence to show
     */
    private static function amount(string $answer, string $exact, bool $home, string $locale): ?string
    {
        $range = AmountRange::tryFromKey($answer, $home);
        if ($range !== null) {
            return Money::toInput($range->cents(), $locale);
        }
        if ($answer !== self::EXACT && ($answer !== '' || $exact === '')) {
            return null;
        }
        if ($exact === '') {
            throw new \InvalidArgumentException('Indiquez le montant, ou choisissez une tranche.');
        }
        // Read here too, so that every wrong amount is pointed out at once.
        Money::parse($exact, $locale);

        return $exact;
    }

    /**
     * @param array<array-key, mixed> $values
     * @param string                  $person empty: the answer is not by person
     */
    private static function text(array $values, string $code, string $person): string
    {
        [$answers, $key] = $person === '' ? [$values, $code] : [is_array($values[$code] ?? null) ? $values[$code] : [], $person];

        return array_key_exists($key, $answers) && is_string($answers[$key]) ? trim($answers[$key]) : '';
    }
}
