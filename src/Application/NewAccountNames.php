<?php

declare(strict_types=1);

namespace Patrimeter\Application;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Names of the accounts, loans and properties added without one: that of their type, with a number when the user already
 * has an account of that name ("Livret A", then "Livret A 2"). They follow the language chosen later (GivenNames).
 */
final class NewAccountNames
{
    /** @param list<string> $taken names of the accounts the user already has */
    public function __construct(private readonly TranslatorInterface $translator, private array $taken) {}

    /** The name typed; without one, the one given by the label of the type (null: unknown type, no name to give). */
    public function of(string $typed, ?string $label): string
    {
        $name = trim($typed);
        if ($name === '' && $label !== null) {
            $given = $name = AccountKind::nameOf($this->translator->trans($label, [], 'account_types'));
            for ($number = 2; in_array($name, $this->taken, true); ++$number) {
                $name = "$given $number";
            }
        }
        $this->taken[] = $name;

        return $name;
    }
}
