<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * docker/entrypoint.sh, run with stand-ins for the commands of the image (« runuser » runs the command as is, except
 * the console, which only prepares the cache folder).
 */
final class ContainerEntrypointTest extends TestCase
{
    private const string ENTRYPOINT = __DIR__ . '/../../docker/entrypoint.sh';

    private string $dir;

    #[\Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/patrimeter-entrypoint-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/bin', 0o700, true);
        mkdir($this->dir . '/app/var', 0o700, true);
    }

    #[\Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * The « web » container backs up the database before a new version, locally. Bug: patrimeter.env goes to the three
     * containers, so its off-server copy (PATRIMETER_BACKUP_COPY, typically « cp -t /offsite », a folder mounted into
     * the « backup » container only) ran in the « web » container too, failed there, and stopped it from starting
     * after the update (found in 4.2.1).
     */
    public function testTheBackupBeforeAnUpdateLeavesTheOffServerCopyToTheBackupContainer(): void
    {
        [$status, $output] = $this->startNewVersion();

        self::assertSame(0, $status, implode("\n", $output));
        self::assertSame(
            $this->dir . "/app/var/backups-before-update||\n",
            (string) @file_get_contents($this->dir . '/backup-settings'),
            'sauvegarde avant la mise à jour, dans le volume des données, sans copie hors du serveur',
        );
        self::assertSame("9.9.9\n", file_get_contents($this->dir . '/app/var/.patrimeter-version'));
        self::assertSame("9.9.9\n", file_get_contents($this->dir . '/app/var/cache/prod/.patrimeter-ready'));
    }

    /**
     * Bug: root created the folders of var/ with install -d and wrote its version files there (redirection, then
     * chown). The content of var/ belongs to the application (www-data): a link planted there handed its target over
     * to www-data at the next start, /etc for instance.
     */
    public function testRootChangesNothingInsideTheDataVolume(): void
    {
        mkdir($this->dir . '/outside', 0o755);
        symlink($this->dir . '/outside', $this->dir . '/app/var/uploads');
        symlink($this->dir . '/outside', $this->dir . '/app/var/backups-before-update');

        [$status, $output] = $this->startNewVersion();

        self::assertSame(0, $status, implode("\n", $output));
        self::assertSame(
            "-d -o www-data -g www-data -m 0700 var\n-d -o www-data -g www-data /run/php\n",
            file_get_contents($this->dir . '/install.log'),
            'root ne crée que var lui-même',
        );
        self::assertSame("-R www-data:www-data var\n", file_get_contents($this->dir . '/chown.log'), 'chown ne suit aucun lien');
        self::assertFalse(is_link($this->dir . '/app/var/backups-before-update'), 'lien retiré avant la sauvegarde');
        self::assertDirectoryExists($this->dir . '/app/var/log');
        self::assertDirectoryExists($this->dir . '/app/var/sessions');
        self::assertSame('755', substr(sprintf('%o', fileperms($this->dir . '/outside')), -3));
    }

    /**
     * Starts the « web » container on version 9.9.9 over the database of 9.9.8, with an off-server copy configured.
     *
     * @return array{int, list<string>}
     */
    private function startNewVersion(): array
    {
        file_put_contents($this->dir . '/app/VERSION', "9.9.9\n");
        file_put_contents($this->dir . '/app/var/patrimeter.sqlite', 'base');
        file_put_contents($this->dir . '/app/var/.patrimeter-version', "9.9.8\n");
        $this->stub('runuser', 'shift 3' . "\n" . 'case "$1" in php) mkdir -p var/cache/prod ;; *) exec "$@" ;; esac');
        foreach (['install', 'chown'] as $command) {
            $this->stub($command, sprintf('printf "%%s\\n" "$*" >> ../%s.log', $command));
        }
        foreach (['php-fpm', 'nginx'] as $command) {
            $this->stub($command, '');
        }
        // patrimeter-backup writes down the off-server settings it receives.
        $this->stub('patrimeter-backup', 'printf "%s|%s|%s\n" "$PATRIMETER_BACKUP_DIR" "${PATRIMETER_BACKUP_AGE_RECIPIENTS-unset}" "${PATRIMETER_BACKUP_COPY-unset}" > ../backup-settings');

        $command = sprintf(
            'env PATH=%s PATRIMETER_DIR=%s PATRIMETER_BACKUP_AGE_RECIPIENTS=%s PATRIMETER_BACKUP_COPY=%s bash %s web 2>&1',
            escapeshellarg($this->dir . '/bin:' . (string) getenv('PATH')),
            escapeshellarg($this->dir . '/app'),
            escapeshellarg('age1qyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqs3290gq'),
            escapeshellarg('cp -t /offsite'),
            escapeshellarg(self::ENTRYPOINT),
        );
        exec($command, $output, $status);

        return [$status, $output];
    }

    private function stub(string $command, string $body): void
    {
        $path = $this->dir . '/bin/' . $command;
        file_put_contents($path, "#!/bin/sh\n$body\nexit 0\n");
        chmod($path, 0o700);
    }
}
