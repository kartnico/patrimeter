<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

/**
 * The interface's icon set: one drawing per name, all on the same 24-unit grid and drawn with the same rounded
 * 2-unit stroke (the .icon rule of app.css), whatever the page. Written as SVG paths in the page (no font, no request,
 * nothing inline for the CSP). Decorative: the text next to an icon says what it means.
 */
final class Icons
{
    /** Name => path of the drawing. */
    public const array PATHS = [
        // Main navigation and its parts.
        'home' => 'M3 11 12 3l9 8v10h-6v-6H9v6H3z',
        'budget' => 'M21.2 15.9A10 10 0 1 1 8 2.8M22 12A10 10 0 0 0 12 2v10z',
        'goal' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 12h.01',
        'entry' => 'M4 20h4L19 9l-4-4L4 16zM14 6l4 4',
        'star' => 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.8l-5.2 2.8 1-5.8L3.5 9.7l5.9-.9z',
        'simulation' => 'M4 4v16h16M8 9l3.5 3.5L14 10l5 5M19 11v4h-4',
        // What a user adds (AccountKind), besides the card, the property, the percentage and "more".
        'savings' => 'M12 6c-2-1.5-5-2-9-2v14c4 0 7 .5 9 2 2-1.5 5-2 9-2V4c-4 0-7 .5-9 2zM12 6v14',
        'umbrella' => 'M12 3v1M3 13a9 9 0 0 1 18 0zM12 13v5.5a2.5 2.5 0 0 1-5 0',
        'chart' => 'M4 4v16h16M8 15l3.5-4 3 2.5L19.5 8M15.5 8h4v4',
        'hourglass' => 'M6 3h12M6 21h12M7 3v3.5C7 9 12 10.5 12 12s-5 3-5 5.5V21M17 3v3.5c0 2.5-5 4-5 5.5s5 3 5 5.5V21',
        'crypto' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM10 8h3a2 2 0 0 1 0 4h-3zM10 12h3.5a2 2 0 0 1 0 4H10zM11.5 6v2M11.5 16v2',
        'building' => 'M5 21V4h9v17M14 9h5v12M3 21h18M8 8h3M8 12h3M8 16h3',
        'gem' => 'M7 4h10l4 6-9 11L3 10zM3 10h18M9 10l3 11 3-11-3-6z',
        'briefcase' => 'M3 8h18v12H3zM9 8V5h6v3M3 13h18',
        // The rest of the navigation, behind "More" on a phone.
        'more' => 'M4.5 12h1M11.5 12h1M18.5 12h1',
        // Header and My account.
        'moon' => 'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z',
        'sun' => 'M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10zM12 1v2M12 21v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1 12h2M21 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4',
        'globe' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
        'lock' => 'M7 11V8a5 5 0 0 1 10 0v3M5 11h14v10H5z',
        'settings' => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 4.5v5M9 14.5v5',
        'eye' => 'M2.5 12C5 7.5 8.2 5.5 12 5.5s7 2 9.5 6.5c-2.5 4.5-5.7 6.5-9.5 6.5S5 16.5 2.5 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
        'eye-off' => 'M2.5 12C5 7.5 8.2 5.5 12 5.5s7 2 9.5 6.5c-2.5 4.5-5.7 6.5-9.5 6.5S5 16.5 2.5 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM4 20 20 4',
        'search' => 'M10 3a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM15 15l6 6',
        'accounts' => 'M3 6h18M3 12h18M3 18h18',
        'property' => 'M4 21V8l8-5 8 5v13M4 21h16M9 21v-6h6v6',
        'carbure' => 'M4 7h16v10H4zM8 7V5h8v2M8 12h8',
        'agents' => 'M5 9h14v11H5zM12 9V6M12 3v1M9 14v1M15 14v1M2 13v3M22 13v3',
        'documentation' => 'M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2zM4 21V5M8 7h7M8 11h7',
        'logout' => 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
        'calendar' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        // Messages and advice.
        'alert' => 'M12 3 2 21h20zM12 10v5M12 18v.5',
        'warning' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v6M12 16v.5',
        'good' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM8 12.5l3 3 5-6',
        'info' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 11v6M12 7.5V8',
        // Ways to start and family.
        'question' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01',
        'pyramid' => 'M12 3 22 20H2zM6.5 13h11M9.3 8h5.4',
        'lines' => 'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01',
        'install' => 'M7 2.5h10a1.5 1.5 0 0 1 1.5 1.5v16a1.5 1.5 0 0 1-1.5 1.5H7A1.5 1.5 0 0 1 5.5 20V4A1.5 1.5 0 0 1 7 2.5zM12 6.5v7M9 10.5l3 3 3-3M11 18h2',
        'close' => 'M6 6l12 12M18 6 6 18',
        // Steps of the installation, drawn like the buttons of the browsers: share and add on an iPhone, a window that
        // goes to the taskbar on a computer.
        'share' => 'M12 14.5V3M8.5 6.5 12 3l3.5 3.5M8.5 10h-3v11h13V10h-3',
        'add-box' => 'M6 3.5h12A2.5 2.5 0 0 1 20.5 6v12a2.5 2.5 0 0 1-2.5 2.5H6A2.5 2.5 0 0 1 3.5 18V6A2.5 2.5 0 0 1 6 3.5zM12 8v8M8 12h8',
        'add-window' => 'M8 4.5H3.5v15h17v-15H16M3.5 16h17M12 3v9M9 9l3 3 3-3',
        'family' => 'M9 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM17 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM3 20a6 6 0 0 1 12 0M13 20a6 6 0 0 1 8-5.6',
        // Challenges.
        'copy' => 'M9 9h11v11H9zM5 15H4V4h11v1',
        'check' => 'M5 12.5l4.5 4.5L19 7.5',
        'flame' => 'M12 3c1 3 5 5 5 10a5 5 0 0 1-10 0c0-2 1-3.5 2-4.5 0 2 1 3 2 3 0-3-1-5 1-8.5z',
        'calendar-check' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4M8.5 15l2.5 2.5 4.5-4.5',
        'shield' => 'M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6z',
        // Encryption reminder of the top bar.
        'shield-check' => 'M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6zM9 12l2 2 4-4',
        'card' => 'M3 7h18v11H3zM3 11h18M7 15h4',
        'percent' => 'M19 5 5 19M6.5 9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM17.5 20a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
    ];

    /**
     * The icon's SVG, with the .icon class and any other given (e.g. "icon-moon").
     *
     * @throws \InvalidArgumentException an unknown name: a typing error, caught by the tests that render the page
     */
    public static function svg(string $name, string $class = ''): string
    {
        $path = self::PATHS[$name] ?? throw new \InvalidArgumentException(sprintf('Unknown icon "%s".', $name));
        $classes = trim('icon ' . $class);

        return sprintf(
            '<svg class="%s" viewBox="0 0 24 24" aria-hidden="true"><path d="%s"/></svg>',
            htmlspecialchars($classes, ENT_QUOTES | ENT_HTML5),
            $path,
        );
    }
}
