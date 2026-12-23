<?php

declare(strict_types=1);

namespace Patrimeter\Application\Form;

/** Texts of the fields a form numbers ("adults[1]", "amounts[12]"). */
final class NumberedTexts
{
    /**
     * Trimmed, by their number; anything else sent is left out.
     *
     * @param array<mixed> $values
     *
     * @return array<int, string>
     */
    public static function of(array $values): array
    {
        $texts = [];
        foreach (array_keys($values) as $key) {
            if (is_int($key) && is_string($values[$key])) {
                $texts[$key] = trim($values[$key]);
            }
        }

        return $texts;
    }
}
