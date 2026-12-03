<?php

declare(strict_types=1);

namespace Patrimeter\Twig;

use Patrimeter\Infrastructure\Mail\MailDelivery;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** mail_configured(): the instance sends emails (sign-in by email address, forgotten password link). */
final class MailExtension extends AbstractExtension
{
    public function __construct(private readonly MailDelivery $mail) {}

    #[\Override]
    public function getFunctions(): array
    {
        return [new TwigFunction('mail_configured', $this->mail->isConfigured(...))];
    }
}
