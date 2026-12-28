<?php

declare(strict_types=1);

namespace Patrimeter\Application;

use Patrimeter\Http\LocalePreference;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A name after "de" in a French sentence: "de Camille", but "d’Emma" and "d’Hélène". In English, the name alone: the
 * translated sentence places it ("Emma's income"). Parameter of t(), or name_of filter of a template; for a month,
 * Month::ofLabel().
 */
final readonly class OfName implements TranslatableInterface
{
    /** A vowel, "y" before a consonant (Yves, not Yaël), or the silent "h" of French first names (Hugo, not Hamza). */
    private const string ELIDED = '/^(?:[aàâäæeéèêëiîïoôöœuùûü]|y(?=[b-df-hj-np-tv-xz])|h(?:adri|ect|[eé]l[eéèo]|enr|erb|erm|erv|ila|ipp|om[eè]|ono|ora|ort|ub|ug|ya))/iu';

    public function __construct(private string $name) {}

    #[\Override]
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        if (($locale ?? $translator->getLocale()) === LocalePreference::ENGLISH) {
            return $this->name;
        }

        return (preg_match(self::ELIDED, $this->name) === 1 ? 'd’' : 'de ') . $this->name;
    }
}
