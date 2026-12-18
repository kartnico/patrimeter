<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Versioned git hooks (.githooks, "make hooks"): executable, and the commit message follows Conventional Commits. */
final class GitHooksTest extends TestCase
{
    private const string HOOKS = __DIR__ . '/../../.githooks';

    public function testTheHooksAreExecutableAndEnabledByMake(): void
    {
        foreach (['pre-commit', 'commit-msg'] as $hook) {
            self::assertTrue(is_executable(self::HOOKS . "/$hook"), "$hook exécutable");
        }
        self::assertStringContainsString('git config core.hooksPath .githooks', (string) file_get_contents(__DIR__ . '/../../Makefile'));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function messages(): iterable
    {
        yield 'type et sujet' => ['feat: serve the API reference', true];
        yield 'avec une portée' => ['fix(api): refuse a decimal amount', true];
        yield 'rupture' => ['refactor!: drop the former token format', true];
        yield 'fusion préparée par git' => ["Merge branch 'feat/x' into 'main'", true];
        yield 'sans type' => ['Ajout de la référence', false];
        yield 'type inconnu' => ['update: the roadmap', false];
        yield 'sans espace' => ['docs:roadmap', false];
    }

    #[DataProvider('messages')]
    public function testTheCommitMessageFollowsConventionalCommits(string $subject, bool $accepted): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'commit-msg');
        file_put_contents($file, "$subject\n\nBody of the message.\n");
        exec('sh ' . escapeshellarg(self::HOOKS . '/commit-msg') . ' ' . escapeshellarg($file) . ' 2>/dev/null', $output, $status);
        unlink($file);

        self::assertSame($accepted ? 0 : 1, $status, $subject);
    }
}
