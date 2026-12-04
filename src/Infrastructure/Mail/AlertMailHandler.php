<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Mail;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\MailHandler;
use Monolog\Level;
use Patrimeter\Application\Settings\InstanceSettings;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Email of a critical error (config/packages/monolog.yaml, "alert_mail"), to ADMIN_EMAIL from MAIL_FROM: the values in
 * force when sending (administration, otherwise environment). Nothing without an address; a failure never makes the
 * request fail (whatfailuregroup).
 */
final class AlertMailHandler extends MailHandler
{
    /**
     * @param \Closure(): InstanceSettings $settings
     * @param \Closure(): MailerInterface  $mailer
     */
    public function __construct(
        #[AutowireServiceClosure(InstanceSettings::class)]
        private readonly \Closure $settings,
        #[AutowireServiceClosure(MailerInterface::class)]
        private readonly \Closure $mailer,
    ) {
        parent::__construct(Level::Debug);
        $this->setFormatter(new LineFormatter(null, null, true, true));
    }

    #[\Override]
    protected function send(string $content, array $records): void
    {
        $settings = ($this->settings)();
        $to = trim($settings->value('ADMIN_EMAIL') ?? '');
        $from = trim($settings->value('MAIL_FROM') ?? '');
        if ($to === '' || $from === '') {
            return;
        }
        ($this->mailer)()->send((new Email())->from(Address::create($from))->to($to)->subject('Patrimeter : erreur critique')->text($content));
    }
}
