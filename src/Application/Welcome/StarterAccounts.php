<?php

declare(strict_types=1);

namespace Patrimeter\Application\Welcome;

use Doctrine\DBAL\Connection;
use Patrimeter\Application\Calendar;
use Patrimeter\Application\Form\HolderField;
use Patrimeter\Application\NewAccountNames;
use Patrimeter\Application\Payload\AccountPayload;
use Patrimeter\Application\PortfolioService;
use Patrimeter\Domain\Account;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\Level;
use Patrimeter\Domain\Money;
use Patrimeter\Domain\UserId;
use Patrimeter\Infrastructure\Persistence\AccountRepository;
use Patrimeter\Infrastructure\Persistence\AccountTypeRepository;
use Patrimeter\Infrastructure\Persistence\BudgetRepository;
use Patrimeter\Infrastructure\Persistence\StatementRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * First accounts of a new user (welcome pages): the common account types of each level of the pyramid, and their
 * creation together, with this month's balance, in one transaction. These first balances are often rough figures: they
 * are flagged "to refine" until the monthly entry saves them again. A type describes what the user already holds,
 * never what they should open. The account types themselves are the reference data of the `account_types` table.
 *
 * From two people in the household, each account has an owner (Holder); several accounts of the same type are as many rows,
 * "livret_a", then "livret_a.2".
 *
 * @phpstan-import-type AccountType from AccountTypeRepository
 * @phpstan-type Row array{key: string, name: ?string, amount: string, holder: string}
 */
final class StarterAccounts
{
    /** Account types offered on the welcome pages, in the order of the reference data. */
    private const array CODES = [
        'residence_principale', 'credit_immo_rp',
        'compte_courant', 'livret_a', 'ldds', 'lep', 'livret_bancaire', 'pel_cel', 'credit_conso',
        'fonds_euros',
        'av_uc', 'pea', 'cto', 'per', 'epargne_salariale',
        'scpi', 'location_nue', 'residence_secondaire', 'credit_immo_locatif',
        'parts_societe', 'crypto', 'or', 'crowdfunding',
    ];

    /** Those that one person holds alone, in France: shown as the first adult's, not the couple's. */
    private const array PERSONAL = ['livret_a', 'ldds', 'lep', 'pel_cel', 'fonds_euros', 'av_uc', 'pea', 'per', 'epargne_salariale'];

    /** Key of a row: the code of the type, then the rank of the account from the second one. */
    private const string ROW = '/\A([a-z_]+)(?:\.([2-9]|[1-9]\d))?\z/';

    public function __construct(
        private readonly AccountTypeRepository $types,
        private readonly PortfolioService $portfolio,
        private readonly Connection $connection,
        private readonly Calendar $calendar,
        private readonly StatementRepository $statements,
        private readonly AccountRepository $accounts,
        private readonly BudgetRepository $budgets,
        private readonly TranslatorInterface $translator,
    ) {}

    /**
     * Types offered, by level (from the base of the pyramid), for one level or for all of them.
     *
     * @return list<array{level: Level, types: list<AccountType>}>
     */
    public function byLevel(?Level $only = null): array
    {
        $types = array_filter($this->types->all(), static fn(array $type): bool => in_array($type['code'], self::CODES, true));
        $groups = [];
        foreach (Level::ordered() as $level) {
            if ($only === null || $only === $level) {
                $groups[] = ['level' => $level, 'types' => array_values(array_filter($types, static fn(array $type): bool => $type['default_level'] === $level->value))];
            }
        }

        return $groups;
    }

    /**
     * Who can hold an account, as in its form: the couple (no name), then each person; empty under two people.
     *
     * @return array<string, ?string>
     */
    public function holders(UserId $owner): array
    {
        return HolderField::choices($this->budgets->household($owner));
    }

    /**
     * Rows of each type on the page: those sent, otherwise an empty one.
     *
     * @param array<array-key, mixed> $sent   key of the row => what was typed
     * @param array<string, ?string>  $owners who can hold an account (holders())
     *
     * @return array<string, non-empty-list<Row>> by type code
     */
    public static function rows(array $sent, array $owners): array
    {
        $rows = [];
        foreach (array_filter($sent, is_array(...)) as $key => $row) {
            if (preg_match(self::ROW, (string) $key, $parts) === 1 && in_array($parts[1], self::CODES, true)) {
                $holder = self::field($row, 'holder');
                $rows[$parts[1]][] = [
                    'key' => $parts[0], 'name' => self::field($row, 'name'), 'amount' => self::field($row, 'amount'),
                    'holder' => array_key_exists($holder, $owners) ? $holder : self::usualHolder($parts[1], $owners),
                ];
            }
        }
        foreach (self::CODES as $code) {
            $rows[$code] ??= [['key' => $code, 'name' => null, 'amount' => '', 'holder' => self::usualHolder($code, $owners)]];
        }

        return $rows;
    }

    /** @param array<string, ?string> $owners the couple first, if there is one */
    private static function usualHolder(string $code, array $owners): string
    {
        $people = array_keys($owners);

        return $owners === [] ? '' : ($people[0] === Holder::COUPLE && in_array($code, self::PERSONAL, true) ? $people[1] : $people[0]);
    }

    /**
     * Creates an account for each row with a balance, this month, all together or none. Rows without a balance are
     * skipped; a loan's balance is its outstanding principal, whatever its sign.
     *
     * @param array<array-key, mixed> $rows key of the row => ['name' => …, 'amount' => …, 'holder' => …]
     *
     * @return array{created: int, errors: array<string, string>} errors by key of the row (nothing created then)
     */
    public function create(UserId $owner, array $rows, string $locale): array
    {
        $owners = $this->holders($owner);
        $names = new NewAccountNames($this->translator, $this->accounts->names($owner));
        $types = [];
        foreach ($this->types->all() as $type) {
            if (in_array($type['code'], self::CODES, true)) {
                $types[$type['code']] = $type;
            }
        }
        $payloads = [];
        $errors = [];
        $openedOn = $this->calendar->currentMonth()->toString() . '-01';
        foreach ($rows as $key => $row) {
            $key = (string) $key;
            $type = preg_match(self::ROW, $key, $parts) === 1 ? $types[$parts[1]] ?? null : null;
            if ($type === null || !is_array($row)) {
                continue;
            }
            $amount = self::field($row, 'amount');
            if ($amount === '') {
                continue;
            }
            $name = self::field($row, 'name');
            if (preg_match(Account::NAME_PATTERN, $name) !== 1) {
                $errors[$key] = 'Indiquez un nom de 1 à 80 caractères.';
                continue;
            }
            try {
                $cents = Money::parse($amount, $locale);
            } catch (\InvalidArgumentException $e) {
                $errors[$key] = $e->getMessage();
                continue;
            }
            $holder = self::field($row, 'holder');
            $holder = array_key_exists($holder, $owners) ? $holder : '';
            // A name left as it was given also says whose account it is.
            $given = $name === self::field($row, 'given') || $name === $this->translator->trans($type['label'], [], 'account_types', $locale);
            $payloads[] = [
                new AccountPayload($given ? $names->given($name, $owners[$holder] ?? null) : $name, $type['id'], null, null, $openedOn, $type['nature'] === 'liability' ? abs($cents) : $cents),
                Holder::of($holder),
            ];
        }
        if ($errors !== []) {
            return ['created' => 0, 'errors' => $errors];
        }
        $month = $this->calendar->currentMonth();
        $this->connection->transactional(function () use ($owner, $payloads, $month): void {
            foreach ($payloads as [$payload, $holder]) {
                $created = $this->portfolio->createAccount($owner, $payload);
                if (isset($created['id']) && is_int($created['id'])) {
                    $this->statements->markApproximate($owner, $created['id'], $month);
                    if ($holder !== null) {
                        $this->accounts->setHolder($owner, $created['id'], $holder);
                    }
                }
            }
        });

        return ['created' => count($payloads), 'errors' => []];
    }

    /**
     * A text field of a row of the form, trimmed; empty if missing or not a text.
     *
     * @param array<array-key, mixed> $row
     */
    private static function field(array $row, string $key): string
    {
        return array_key_exists($key, $row) && is_string($row[$key]) ? trim($row[$key]) : '';
    }
}
