<?php

declare(strict_types=1);

namespace Patrimeter\Application;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Names of the accounts, loans and properties added without one: that of their type, with a number when the user already
 * has an account of that name ("Livret A", then "Livret A 2"); on the welcome pages, followed by the first name of the person
 * who holds it ("Livret A · Camille"). They follow the language chosen later (GivenNames).
 */
final class NewAccountNames
{
    /** Between the name given to an account and the first name of the person who holds it. */
    public const string HELD_BY = ' · ';
    /** Room left for the number, in the 80 characters of a name (Account::NAME_PATTERN). */
    private const int MAX_LENGTH = 76;

    /** @param list<string> $taken names of the accounts the user already has */
    public function __construct(private readonly TranslatorInterface $translator, private array $taken) {}

    /** The name typed; without one, the one given by the label of the type (null: unknown type, no name to give). */
    public function of(string $typed, ?string $label): string
    {
        $name = trim($typed);
        if ($name === '' && $label !== null) {
            return $this->given(AccountKind::nameOf($this->translator->trans($label, [], 'account_types')));
        }
        $this->taken[] = $name;

        return $name;
    }

    /** A name given by Patrimeter, with the first name of the only person who holds the account, and a number if it is taken. */
    public function given(string $given, ?string $person = null): string
    {
        $given = $person === null ? $given : mb_substr($given . self::HELD_BY . $person, 0, self::MAX_LENGTH);
        $name = $given;
        for ($number = 2; in_array($name, $this->taken, true); ++$number) {
            $name = "$given $number";
        }
        $this->taken[] = $name;

        return $name;
    }
}
