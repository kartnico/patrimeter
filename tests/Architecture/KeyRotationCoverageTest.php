<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The rotation of the data key (app:user:rotate-key) encrypts every encrypted table again: a table with a ciphertext
 * column added without its repository in UserRotateKeyCommand would stay sealed with the old key, unreadable after
 * the rotation. The key envelopes are rewritten by the command itself.
 */
final class KeyRotationCoverageTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    /** Sealed with the password or the recovery key, not with the data key: the command replaces them. */
    private const array REWRITTEN_BY_THE_COMMAND = ['key_envelopes'];

    public function testEveryEncryptedTableIsEncryptedAgainByTheRotation(): void
    {
        $command = (string) file_get_contents(self::ROOT . '/src/Command/UserRotateKeyCommand.php');
        $tables = self::encryptedTables();
        self::assertContains('simulation_scenarios', $tables);
        self::assertContains('projection_scenarios', $tables);

        foreach (array_diff($tables, self::REWRITTEN_BY_THE_COMMAND) as $table) {
            $repository = self::repositoryOf($table);
            self::assertNotNull($repository, "Aucun dépôt ne chiffre de nouveau la table $table (reencryptAll).");
            self::assertSame(1, preg_match('/private readonly ' . $repository . ' \$(\w+)/', $command, $property), "$repository absent de UserRotateKeyCommand.");
            self::assertStringContainsString('$this->' . $property[1] . '->reencryptAll(', $command, "$repository::reencryptAll() n'est pas appelé.");
        }
    }

    /** @return list<string> tables created with a ciphertext column by the migrations */
    private static function encryptedTables(): array
    {
        $tables = [];
        foreach (self::files(self::ROOT . '/migrations/Version*.php') as $migration) {
            preg_match_all('/CREATE TABLE (\w+) \((.*?)\n\s*\)\n/s', (string) file_get_contents($migration), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $table, $columns]) {
                if (preg_match('/^\s*ciphertext\s/m', $columns) === 1) {
                    $tables[] = $table;
                }
            }
        }

        return array_values(array_unique($tables));
    }

    /** @return list<string> */
    private static function files(string $pattern): array
    {
        $files = glob($pattern);
        self::assertIsArray($files);
        self::assertNotEmpty($files, $pattern);

        return $files;
    }

    /** Short name of the repository that encrypts the table again, or null. */
    private static function repositoryOf(string $table): ?string
    {
        foreach (self::files(self::ROOT . '/src/Infrastructure/Persistence/*Repository.php') as $file) {
            $code = (string) file_get_contents($file);
            if (str_contains($code, 'function reencryptAll(') && preg_match('/(UPDATE|FROM) ' . $table . '\b/', $code) === 1) {
                return basename($file, '.php');
            }
        }

        return null;
    }
}
