<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Integration;

use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * A command mistyped on the server went out as « erreur critique » by e-mail (seen on 2026-12-31): only what breaks inside
 * a command is one.
 */
final class MistypedCommandTest extends KernelTestCase
{
    /** @return iterable<string, array{string, string}> what is typed, and a part of the answer */
    public static function mistakes(): iterable
    {
        yield 'unknown command' => ['scheduler:age', 'scheduler'];
        yield 'missing argument' => ['app:user:create', 'email'];
        yield 'unknown option' => ['app:user:list --nope', '--nope'];
    }

    #[DataProvider('mistakes')]
    public function testAMistypedCommandIsAnsweredOnTheSpotAndSendsNoAlert(string $typed, string $answer): void
    {
        [$log, $output] = $this->type($typed);

        self::assertStringContainsString($answer, $output);
        self::assertFalse($log->hasCriticalRecords(), 'no alert by e-mail (config/packages/monolog.yaml, "alert")');
        self::assertTrue($log->hasErrorThatPasses(static fn(LogRecord $record): bool => str_contains(self::message($record), $answer)), 'kept in the log');
    }

    public function testWhatBreaksInsideACommandIsStillCritical(): void
    {
        $broken = (new Command('test:broken'))->setCode(static fn(): never => throw new \RuntimeException('The disk is full.'));

        [$log, $output] = $this->type('test:broken', $broken);

        self::assertStringContainsString('The disk is full.', $output);
        self::assertTrue($log->hasCriticalThatPasses(static fn(LogRecord $record): bool => self::message($record) === 'The disk is full.'));
    }

    /** The error itself: the record quotes it from its context. */
    private static function message(LogRecord $record): string
    {
        $message = $record->context['message'] ?? null;
        self::assertIsString($message);

        return $message;
    }

    /** @return array{TestHandler, string} what the console wrote in the log, and on the screen */
    private function type(string $line, ?Command $extra = null): array
    {
        $application = new Application(self::bootKernel());
        $application->setAutoExit(false);
        if ($extra !== null) {
            $application->addCommand($extra);
        }
        self::getContainer()->get('monolog.logger.console')->pushHandler($log = new TestHandler());

        self::assertNotSame(Command::SUCCESS, $application->run(new StringInput($line), $output = new BufferedOutput()));

        return [$log, $output->fetch()];
    }
}
