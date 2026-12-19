<?php

declare(strict_types=1);

namespace Patrimeter\Application\Form;

use Patrimeter\Domain\Budget\Household;
use Patrimeter\Domain\Holder;
use Patrimeter\Domain\OwnershipShares;

/**
 * "Titulaire" field of the account and property forms: the couple (with the first adult's part, in percent), then
 * each person of the household (Budget › Foyer). Shown from two people in the household; an account that has no
 * holder yet shows the household's default (Holder::partOf()).
 */
final class HolderField
{
    /**
     * What the form shows: the choices (key => first name; the couple has none, its label names both adults), the
     * key chosen and the first adult's part; the first names of the adults for the couple's label.
     *
     * @return array{choices: array<string, ?string>, key: string, share: string, first: ?string, second: ?string}
     */
    public static function view(?Household $household, ?Holder $holder, string $locale, ?string $typedKey = null, ?string $typedShare = null): array
    {
        $choices = self::choices($household);
        $couple = array_key_exists(Holder::COUPLE, $choices);
        $key = $typedKey ?? ($holder !== null && array_key_exists($holder->key, $choices) ? $holder->key : ($couple ? Holder::COUPLE : 'adulte-1'));
        $share = $typedShare ?? OwnershipShares::formatPercent($holder !== null && $holder->key === Holder::COUPLE ? $holder->firstShare : OwnershipShares::HALF, $locale);

        return [
            'choices' => $choices,
            'key' => $key,
            'share' => $share,
            'first' => $household->adults[Household::FIRST_ADULT] ?? null,
            'second' => $household->adults[Household::SECOND_ADULT] ?? null,
        ];
    }

    /**
     * Holder sent by the form ("holder", and "holder_share" for the couple), and the error of the part; no holder
     * without the field (under two people in the household).
     *
     * @param array<mixed> $input
     *
     * @return array{holder: ?Holder, sent: bool, errors: array<string, string>}
     */
    public static function read(array $input, ?Household $household): array
    {
        $choices = self::choices($household);
        $key = self::text($input['holder'] ?? null);
        if ($choices === [] || !array_key_exists($key, $choices)) {
            return ['holder' => null, 'sent' => false, 'errors' => []];
        }
        $share = $key === Holder::COUPLE ? OwnershipShares::parsePercent(self::text($input['holder_share'] ?? null)) : OwnershipShares::FULL;
        if ($share === null) {
            return ['holder' => null, 'sent' => false, 'errors' => ['holder_share' => 'Part invalide : un pourcentage supérieur à 0 et au plus 100.']];
        }

        return ['holder' => Holder::of($key, $share), 'sent' => true, 'errors' => []];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** @return array<string, ?string> the couple first (no name), then each person; empty under two people */
    private static function choices(?Household $household): array
    {
        $people = $household === null ? [] : Holder::people($household);
        if ($household === null || count($people) < 2) {
            return [];
        }

        return (count($household->adults) > 1 ? [Holder::COUPLE => null] : []) + $people;
    }
}
