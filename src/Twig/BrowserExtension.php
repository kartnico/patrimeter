<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Filter "browser_name": the browser and the system read in a user agent ("Edge sur iPhone"), for the lists of sessions,
 * of trusted browsers and of sign-ins. The version is left out: it changes every month.
 */
final class BrowserExtension extends AbstractExtension
{
    /** Name => mark in the user agent. The first found is the right one: a browser also names those it is built like. */
    private const array BROWSERS = [
        'Edge' => '~Edg(e|A|iOS)?/~',
        'Opera' => '~(OPR|OPT|Opera)/~',
        'Samsung Internet' => '~SamsungBrowser/~',
        'Firefox' => '~(Firefox|FxiOS)/~',
        'Chrome' => '~(Chrome|CriOS)/~',
        'Safari' => '~Version/.* Safari/~',
    ];
    private const array SYSTEMS = [
        'iPhone' => '~iPhone|iPod~',
        'iPad' => '~iPad~',
        'Android' => '~Android~',
        'ChromeOS' => '~CrOS~',
        'Windows' => '~Windows~',
        'Mac' => '~Macintosh~',
        'Linux' => '~Linux~',
    ];

    public function __construct(private readonly TranslatorInterface $translator) {}

    #[\Override]
    public function getFilters(): array
    {
        return [new TwigFilter('browser_name', $this->name(...))];
    }

    /** The part found when there is only one (application installed on an iPhone), the user agent itself without any (script). */
    public function name(?string $userAgent): string
    {
        $browser = self::first(self::BROWSERS, $userAgent ?? '');
        $system = self::first(self::SYSTEMS, $userAgent ?? '');

        return $browser !== null && $system !== null
            ? $this->translator->trans('%browser% sur %system%', ['%browser%' => $browser, '%system%' => $system])
            : $browser ?? $system ?? $userAgent ?? '—';
    }

    /** @param array<string, non-empty-string> $marks */
    private static function first(array $marks, string $userAgent): ?string
    {
        foreach ($marks as $name => $mark) {
            if (preg_match($mark, $userAgent) === 1) {
                return $name;
            }
        }

        return null;
    }
}
