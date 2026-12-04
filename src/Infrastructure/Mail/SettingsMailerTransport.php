<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Mail;

use Patrimeter\Application\Settings\InstanceSettings;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Mail transport of the application: the one of the environment (SMTP_* variables, config/packages/mailer.yaml), unless
 * the mail settings were changed in the administration; then a transport built from them, when sending (never while
 * the mailer is built, which the logger needs before the database).
 */
#[AsDecorator('mailer.transports')]
final class SettingsMailerTransport implements TransportInterface
{
    private const array SMTP_SETTINGS = ['SMTP_ENABLED', 'SMTP_HOST', 'SMTP_PORT', 'SMTP_ENCRYPTION', 'SMTP_USER', 'SMTP_PASSWORD'];

    /** @param \Closure(): InstanceSettings $settings */
    public function __construct(
        #[AutowireDecorated]
        private readonly TransportInterface $environment,
        #[AutowireServiceClosure(InstanceSettings::class)]
        private readonly \Closure $settings,
        private readonly EventDispatcherInterface $dispatcher,
    ) {}

    #[\Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $settings = ($this->settings)();
        if (!$settings->smtpEnabled()) {
            return null;
        }

        return $this->transport($settings)->send($message, $envelope);
    }

    #[\Override]
    public function __toString(): string
    {
        return 'patrimeter-settings';
    }

    private function transport(InstanceSettings $settings): TransportInterface
    {
        foreach (self::SMTP_SETTINGS as $name) {
            if ($settings->override($name) !== null) {
                $value = static fn(string $name): string => $settings->value($name) ?? '';

                return Transport::fromDsn(
                    SmtpDsnEnvVarProcessor::dsn($value('SMTP_HOST'), $value('SMTP_ENCRYPTION'), $value('SMTP_PORT'), $value('SMTP_USER'), $value('SMTP_PASSWORD')),
                    $this->dispatcher instanceof \Symfony\Contracts\EventDispatcher\EventDispatcherInterface ? $this->dispatcher : null,
                );
            }
        }

        return $this->environment;
    }
}
