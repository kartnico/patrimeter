<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Mail;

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
    ) {}

    public function isConfigured(): bool
    {
        return $this->host !== null && trim($this->host) !== '';
    }
}
