<?php

declare(strict_types=1);

namespace Patrimeter\Command;

use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * A command that someone mistyped (unknown name, missing argument, unknown option): the console answers on their screen,
 * and the log keeps it. Symfony's own listener would record a critical error, which sends an alert by e-mail
 * (config/packages/monolog.yaml).
 */
#[WithMonologChannel('console')]
final class MistypedCommandListener
{
    public function __construct(private readonly LoggerInterface $logger) {}

    /** Before Symfony's listener (priority -128), which then does not run. */
    #[AsEventListener(event: ConsoleEvents::ERROR)]
    public function onConsoleError(ConsoleErrorEvent $event): void
    {
        $error = $event->getError();
        if (!$error instanceof ExceptionInterface || $error instanceof LogicException) {
            return;
        }
        $this->logger->error('Command not understood: {message}', ['message' => $error->getMessage()]);
        $event->stopPropagation();
    }
}
