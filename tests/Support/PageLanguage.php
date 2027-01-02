<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Support;

use Symfony\Component\Translation\MessageCatalogueInterface;

/**
 * Finds what a page writes in the other language: a text of the interface left untranslated, a suggested name stored in
 * the language of another day, a French punctuation in English. Reads everything that is displayed or read out: texts,
 * titles, labels, placeholders, values, drawings, words given to the scripts. Left out: the passages that say themselves
 * that they are in another language (lang attribute, WCAG 3.1.2) or that they are not to be translated (translate="no"),
 * the code, and the names typed by the test.
 */
final class PageLanguage
{
    private const array ATTRIBUTES = ['title', 'aria-label', 'alt', 'placeholder', 'label', 'content', 'value'];

    /** What a language never writes: the everyday words, the accents, the punctuation and the amounts of the other one. */
    private const array FOREIGN = [
        'fr' => '/\b(?:the|of|and|your|you|with|from|this|that|these|is|are|was|will|have|has|not|to|for|by|its|each|every|all|no|when|which|months?|years?|accounts?|savings|loans?|amounts?'
            . '|january|february|march|april|may|june|july|august|september|october|november|december)\b|€\d|\d%/iu',
        'en' => '/[àâæçèéêëîïôœùûüÿ«»]|\b(?:le|la|les|des|du|de|une|et|est|sont|vos|votre|vous|pour|avec|dans|sur|par|pas|ce|cette|qui|que|ou|au|aux|mois|comptes?|soldes?'
            . '|janvier|février|mars|avril|mai|juin|juillet|août|septembre|octobre|novembre|décembre)\b|\s[:;?!](?:\s|$)|\d\s*€|\d\s%/iu',
    ];

    /** French products and sources, called by their name in English too. */
    private const array PROPER_NOUNS = [
        'Livret A', 'Livret jeune', 'fonds euros', 'Histoire de vie et Patrimoine', 'La Banque Postale', 'Avenue des Investisseurs',
    ];

    /** @var array<string, array<string, true>> by language of the page: texts of the interface that only the other one has */
    private readonly array $messages;

    public function __construct(MessageCatalogueInterface $english)
    {
        $texts = ['fr' => [], 'en' => []];
        foreach (['messages', 'validators', 'levels', 'account_types'] as $domain) {
            foreach ($english->all($domain) as $french => $translation) {
                foreach (['fr' => (string) $french, 'en' => is_string($translation) ? $translation : ''] as $language => $text) {
                    foreach (explode('|', $text) as $form) {
                        $texts[$language][self::key($form)] = true;
                    }
                }
            }
        }
        $this->messages = ['fr' => array_diff_key($texts['en'], $texts['fr']), 'en' => array_diff_key($texts['fr'], $texts['en'])];
    }

    /**
     * @param list<string> $typed names typed by the test, the same in both languages
     *
     * @return list<string> texts of the page in the other language than its own
     */
    public function foreignTexts(string $html, array $typed = []): array
    {
        [$root, $language] = self::open($html);

        return $this->select($root, $language, fn(string $text): bool => !str_contains($text, '@')
            && $this->isForeign(str_ireplace([...$typed, ...self::PROPER_NOUNS], '…', $text), $language));
    }

    /**
     * Texts of a French page that a narrow screen can cut before « : », « ; », « ! », « ? », « » » or « % », or after « « »:
     * their space is an ordinary one (Translation\FrenchSpacing).
     *
     * @return list<string>
     */
    public function loosePunctuation(string $html): array
    {
        [$root, $language] = self::open($html);

        return $language !== 'fr' ? [] : $this->select($root, $language, static fn(string $text): bool => preg_match('/ [:;!?»](?![\w\/])| %(?!\w)|« /u', $text) === 1);
    }

    /** @return array{\DOMElement, string} the page and its language */
    private static function open(string $html): array
    {
        $document = new \DOMDocument();
        // The parser does not know the elements of HTML 5: its warnings say nothing of the page.
        $errors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        $root = $document->documentElement;
        $language = $root?->getAttribute('lang');
        if ($root === null || !isset(self::FOREIGN[$language])) {
            throw new \InvalidArgumentException('Page sans langue.');
        }

        return [$root, $language];
    }

    /**
     * @param \Closure(string): bool $is
     *
     * @return list<string> texts of the page chosen this way, each one once
     */
    private function select(\DOMElement $root, string $language, \Closure $is): array
    {
        $found = [];
        foreach ($this->texts($root, $language) as $text) {
            if ($is($text)) {
                $found[$text] = true;
            }
        }

        return array_map(strval(...), array_keys($found));
    }

    /** Number of words, accents, punctuation marks and amounts of the other language in a text. */
    public static function countForeign(string $text, string $language): int
    {
        return (int) preg_match_all(self::FOREIGN[$language], str_ireplace(self::PROPER_NOUNS, '…', $text));
    }

    private function isForeign(string $text, string $language): bool
    {
        if (preg_match(self::FOREIGN[$language], $text) === 1) {
            return true;
        }
        $parts = preg_split('/[·:;,()“”…|\d€%+–—]+/u', $text);
        foreach ([$text, ...($parts === false ? [] : $parts)] as $part) {
            // An acronym (PEA, API) or a unit (Go) belongs to no language.
            if (preg_match('/\pL{2}\p{Ll}/u', $part) === 1 && isset($this->messages[$language][self::key($part)])) {
                return true;
            }
        }

        return false;
    }

    /** @return iterable<string> */
    private function texts(\DOMElement $element, string $language): iterable
    {
        if ($element->getAttribute('translate') === 'no' || ($element->hasAttribute('lang') && $element->getAttribute('lang') !== $language)) {
            return;
        }
        if (in_array($element->nodeName, ['script', 'style', 'code'], true)) {
            if ($element->getAttribute('type') === 'application/json') {
                foreach ($this->strings(json_decode($element->textContent, true)) as $text) {
                    // An address or a CSS selector is not a text.
                    if (preg_match('~\A[/.#]~', $text) !== 1) {
                        yield $text;
                    }
                }
            }

            return;
        }
        foreach (self::ATTRIBUTES as $name) {
            // The value of a hidden field, of a choice or of a button is for the server.
            if ($name !== 'value' || ($element->nodeName === 'input' && in_array($element->getAttribute('type'), ['', 'text', 'search', 'submit'], true))) {
                yield from $this->strings($element->getAttribute($name));
            }
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                yield from $this->texts($child, $language);
            } elseif ($child instanceof \DOMText) {
                yield from $this->strings($child->data);
            }
        }
    }

    /** @return iterable<string> the texts of this value that hold words or amounts, on one line */
    private function strings(mixed $value): iterable
    {
        if (is_array($value)) {
            foreach (array_diff_key($value, ['code' => true]) as $item) {
                yield from $this->strings($item);
            }
        } elseif (is_string($value) && preg_match('/\pL{2}|[€%]/u', $value) === 1) {
            // The spaces and the line breaks of the template; a no-break space stays.
            yield trim((string) preg_replace('/[ \t\r\n]+/', ' ', $value));
        }
    }

    private static function key(string $text): string
    {
        return mb_strtolower((string) preg_replace('/^[^\pL\d]+|[^\pL\d]+$/u', '', $text));
    }
}
