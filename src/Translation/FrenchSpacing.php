<?php

declare(strict_types=1);

namespace Patrimeter\Translation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\Formatter\IntlFormatterInterface;
use Symfony\Component\Translation\Formatter\MessageFormatterInterface;

/**
 * French punctuation keeps its space, and that space never ends a line: without it, a phone starts a line with « ; » or
 * leaves an opening quotation mark alone at the end of one. The texts of the code hold ordinary spaces; the translator puts
 * the right ones when it writes a French sentence, before it fills in the words of the user, which never change.
 */
final class FrenchSpacing implements MessageFormatterInterface, IntlFormatterInterface
{
    /**
     * Before « : », « » » and a percent sign (never the one that opens a parameter) and after « « », the width of a word
     * space; before « ; », « ! » and « ? », a narrow one.
     */
    private const array SPACES = ['/ (?=[:\x{BB}]|%(?!\w))|(?<=\x{AB}) /u' => self::WORD, '/ (?=[;!?])/u' => self::NARROW];
    private const string WORD = "\u{00A0}";
    private const string NARROW = "\u{202F}";

    public function __construct(
        #[Autowire(service: 'translator.formatter.default')]
        private readonly IntlFormatterInterface&MessageFormatterInterface $formatter,
    ) {}

    /** @param array<array-key, mixed> $parameters */
    #[\Override]
    public function format(string $message, string $locale, array $parameters = []): string
    {
        return $this->formatter->format(self::of($message, $locale), $locale, $parameters);
    }

    /** @param array<array-key, mixed> $parameters */
    #[\Override]
    public function formatIntl(string $message, string $locale, array $parameters = []): string
    {
        return $this->formatter->formatIntl(self::of($message, $locale), $locale, $parameters);
    }

    /** The same text with ordinary spaces, where no line is ever cut: the subject of an e-mail. */
    public static function plain(string $text): string
    {
        return strtr($text, [self::WORD => ' ', self::NARROW => ' ']);
    }

    /** A text of this language with its no-break spaces; only French has any. */
    public static function of(string $text, string $locale): string
    {
        return str_starts_with($locale, 'fr') ? preg_replace(array_keys(self::SPACES), array_values(self::SPACES), $text) ?? $text : $text;
    }
}
