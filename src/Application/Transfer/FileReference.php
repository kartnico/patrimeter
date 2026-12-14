<?php

declare(strict_types=1);

namespace Patrimeter\Application\Transfer;

/**
 * Reference of an item in an export file (an account, a budget line): an integer or a string, compared as text; any
 * other value reads as no reference. One rule for every reader of the file.
 */
final class FileReference
{
    public static function key(mixed $ref): string
    {
        return is_int($ref) || is_string($ref) ? (string) $ref : '';
    }
}
