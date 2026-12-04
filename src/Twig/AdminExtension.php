<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** admin_navigation(): the entries of the administration's navigation (admin/_layout.html.twig). */
final class AdminExtension extends AbstractExtension
{
    /** @var list<array{section: string, route: string, icon: string, label: string}> labels in French (translation keys) */
    public const array NAVIGATION = [
        ['section' => 'status', 'route' => 'app_admin', 'icon' => 'shield', 'label' => 'État'],
        ['section' => 'users', 'route' => 'app_admin_users', 'icon' => 'user', 'label' => 'Utilisateurs'],
        ['section' => 'settings', 'route' => 'app_admin_settings', 'icon' => 'lock', 'label' => 'Réglages'],
        ['section' => 'journal', 'route' => 'app_admin_journal', 'icon' => 'calendar', 'label' => 'Journal'],
    ];

    #[\Override]
    public function getFunctions(): array
    {
        return [new TwigFunction('admin_navigation', static fn(): array => self::NAVIGATION)];
    }
}
