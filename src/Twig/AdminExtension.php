<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Application\Settings\InstanceSettings;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * admin_navigation(): the entries of the administration's navigation (admin/_layout.html.twig); admin_shortcut(): the
 * link to the administration in the account menu of the users, off unless ADMIN_SHORTCUT is true.
 */
final class AdminExtension extends AbstractExtension
{
    /** @var list<array{section: string, route: string, icon: string, label: string}> labels in French (translation keys) */
    public const array NAVIGATION = [
        ['section' => 'status', 'route' => 'app_admin', 'icon' => 'shield', 'label' => 'État'],
        ['section' => 'users', 'route' => 'app_admin_users', 'icon' => 'user', 'label' => 'Utilisateurs'],
        ['section' => 'settings', 'route' => 'app_admin_settings', 'icon' => 'settings', 'label' => 'Réglages'],
        ['section' => 'journal', 'route' => 'app_admin_journal', 'icon' => 'calendar', 'label' => 'Journal'],
    ];

    public function __construct(private readonly InstanceSettings $settings) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_navigation', static fn(): array => self::NAVIGATION),
            new TwigFunction('admin_shortcut', fn(): bool => filter_var($this->settings->value('ADMIN_SHORTCUT'), FILTER_VALIDATE_BOOL)),
        ];
    }
}
