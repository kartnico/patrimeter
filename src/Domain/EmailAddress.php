<?php

declare(strict_types=1);

namespace Patrimeter\Domain;

/**
 * Email address entered by the user: validation (browsers' rule for
 * `<input type="email">`, maximum length of 254 characters) and normalised form
 * (no surrounding spaces, lowercase), which serves as the sign-in identifier. On an instance without SMTP, an account
 * is identified by a login instead, kept in the same place.
 */
final class EmailAddress
{
    public const int MAX_LENGTH = 254;

    /**
     * Rule of the HTML specification for type="email" (ASCII only), without a leading, trailing or
     * doubled dot in the local part: such addresses, which the mailer refuses, cannot receive any email.
     */
    private const string PATTERN = '/\A[a-z0-9!#$%&\'*+\/=?^_`{|}~-]+(?:\.[a-z0-9!#$%&\'*+\/=?^_`{|}~-]+)*@[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/';

    /**
     * Login of an account created without email (instance without SMTP): 3 to 40 characters, lowercase letters,
     * digits, dots, hyphens and underscores, starting and ending with a letter or a digit.
     */
    private const string LOGIN_PATTERN = '/\A[a-z0-9](?:[a-z0-9._-]{1,38})[a-z0-9]\z/';

    /** Normalised login (lowercase), or null if it is invalid. */
    public static function normalizeLogin(string $input): ?string
    {
        $login = strtolower(trim($input));

        return preg_match(self::LOGIN_PATTERN, $login) === 1 ? $login : null;
    }

    /** Sign-in identifier: an email address, or a login; normalised, or null if it is neither. */
    public static function normalizeIdentifier(string $input): ?string
    {
        return self::normalize($input) ?? self::normalizeLogin($input);
    }

    /** True for an email address, false for a login (an account without email). */
    public static function isEmail(string $identifier): bool
    {
        return str_contains($identifier, '@');
    }

    /** Normalised address, or null if it is invalid. */
    public static function normalize(string $input): ?string
    {
        $email = strtolower(trim($input));
        if ($email === '' || strlen($email) > self::MAX_LENGTH || preg_match(self::PATTERN, $email) !== 1) {
            return null;
        }

        return $email;
    }
}
