<?php

declare(strict_types=1);

namespace Patrimeter\Application\Welcome;

use Patrimeter\Domain\AmountRange;
use Patrimeter\Domain\Money;
use Patrimeter\Domain\UserId;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Simple questions for beginners (welcome page): one question per account type, in everyday words, answered by "no",
 * by a range of amounts or by an exact amount. The answers create the first accounts through StarterAccounts (balances
 * flagged "to refine"). A question describes what the user may already hold, never what they should open.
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

    public function __construct(
        private readonly StarterAccounts $starters,
        private readonly TranslatorInterface $translator,
    ) {}

    /**
     * The questions, in order.
     *
     * @return list<array{code: string, question: string, why: string, ranges: list<AmountRange>}>
     */
    public function questions(): array
    {
        $questions = [];
        foreach (self::QUESTIONS as $code => [$question, $why, , $home]) {
            $questions[] = ['code' => $code, 'question' => $question, 'why' => $why, 'ranges' => $home ? AmountRange::home() : AmountRange::savings()];
        }

        return $questions;
    }

    /** @return list<TranslatableMessage> names of the accounts created, one per question */
    public static function accountNames(): array
    {
        return array_map(static fn(array $question): TranslatableMessage => new TranslatableMessage($question[2]), array_values(self::QUESTIONS));
    }

    /**
     * Creates the accounts answered (all or none).
     *
     * @param array<array-key, mixed> $answers type code => "" (no), a range key or EXACT
     * @param array<array-key, mixed> $amounts type code => exact amount typed
     *
     * @return array{created: int, errors: array<string, string>} errors by type code (nothing created then)
     */
    public function answer(UserId $owner, array $answers, array $amounts, string $locale): array
    {
        $rows = [];
        $errors = [];
        foreach (self::QUESTIONS as $code => [, , $name, $home]) {
            $answer = self::text($answers, $code);
            $exact = self::text($amounts, $code);
            $range = AmountRange::tryFromKey($answer, $home);
            if ($range !== null) {
                $amount = Money::toInput($range->cents(), $locale);
            } elseif ($answer === self::EXACT || ($answer === '' && $exact !== '')) {
                if ($exact === '') {
                    $errors[$code] = 'Indiquez le montant, ou choisissez une tranche.';
                    continue;
                }
                // Read here too, so that every wrong amount is pointed out at once.
                try {
                    Money::parse($exact, $locale);
                } catch (\InvalidArgumentException $e) {
                    $errors[$code] = $e->getMessage();
                    continue;
                }
                $amount = $exact;
            } else {
                continue;
            }
            $rows[$code] = ['name' => $this->translator->trans($name, [], 'messages', $locale), 'amount' => $amount];
        }
        if ($errors !== []) {
            return ['created' => 0, 'errors' => $errors];
        }

        return $this->starters->create($owner, $rows, $locale);
    }

    /** @param array<array-key, mixed> $values */
    private static function text(array $values, string $key): string
    {
        return array_key_exists($key, $values) && is_string($values[$key]) ? trim($values[$key]) : '';
    }
}
