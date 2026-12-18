<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Support;

use Psr\Log\AbstractLogger;

/** Keeps every line logged, for the assertions. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $logs = [];

    #[\Override]
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->logs[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
