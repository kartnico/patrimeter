<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Mail;

use Patrimeter\Application\Settings\InstanceSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Whether this instance sends emails (SMTP_HOST set). Without them, an account is created with a login instead of an
 * email address, ready at once (no link to confirm), and no forgotten password link is offered: the administrator
 * resets the password (docs/installation.md).
 */
final class MailDelivery
{
    public function __construct(
        #[Autowire('%env(default::SMTP_HOST)%')]
        private readonly ?string $host,
        private readonly InstanceSettings $settings,
    ) {}

    public function isConfigured(): bool
    {
        $host = $this->settings->override('SMTP_HOST') ?? $this->host;

        return $this->settings->smtpEnabled() && $host !== null && trim($host) !== '';
    }
}
