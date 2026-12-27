<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * docker/compose.yaml reads its env_file relative to its own folder: the "compose-config" CI job must copy the
 * template there (regression of 2.15.0: the template was copied to the repository root after the move to docker/,
 * and docker compose did not find patrimeter.env).
 */
final class ComposeConfigTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    public function testTheCiCopiesTheConfigurationTemplateWhereComposeReadsIt(): void
    {
        $compose = Yaml::parseFile(self::ROOT . '/docker/compose.yaml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($compose);
        $envFiles = [];
        foreach ($this->services($compose) as $service) {
            foreach ((array) ($service['env_file'] ?? []) as $file) {
                self::assertIsString($file);
                $envFiles[] = 'docker/' . $file;
            }
        }
        self::assertNotSame([], $envFiles, 'compose.yaml declares its configuration file');

        $ci = (string) file_get_contents(self::ROOT . '/.gitlab-ci.yml');
        foreach (array_unique($envFiles) as $file) {
            self::assertStringContainsString("cp docker/patrimeter.env.example $file\n", $ci, "compose-config creates $file");
        }
    }

    /**
     * The health check of the container asks the health page, which opens no session: a page would send a cookie without
     * HTTPS from inside the container, and /sante warned for ever about a sign-in that works (since 4.1.0).
     */
    public function testTheHealthCheckOpensNoSession(): void
    {
        foreach (['docker/Dockerfile', 'docker/compose.yaml'] as $file) {
            $content = (string) file_get_contents(self::ROOT . '/' . $file);
            self::assertSame(1, preg_match("~file_get_contents\\('http://127\\.0\\.0\\.1:8080([^']+)'\\)~", $content, $match), $file);
            self::assertSame('/sante', $match[1], $file);
        }
    }

    /**
     * HTTPS without a reverse proxy: a container of its own, only started when it is chosen in .env (COMPOSE_PROFILES).
     * It holds the certificate and faces the Internet: never the volumes of the data nor of the backups.
     */
    public function testHttpsIsAContainerApartChosenByItsName(): void
    {
        $compose = Yaml::parseFile(self::ROOT . '/docker/compose.yaml', Yaml::PARSE_CUSTOM_TAGS);
        self::assertIsArray($compose);
        self::assertIsArray($compose['services']);
        $started = array_keys(array_filter($compose['services'], static fn(mixed $service): bool => is_array($service) && !isset($service['profiles'])));
        self::assertSame(['app', 'scheduler', 'backup'], $started, 'nothing more behind a reverse proxy');
        self::assertSame(['app', 'scheduler', 'backup', 'letsencrypt', 'certificate'], array_keys($compose['services']));
        foreach (['letsencrypt' => 'letsencrypt:/var/lib/patrimeter-https', 'certificate' => './certificate:/etc/patrimeter/certificate:ro,z'] as $mode => $volume) {
            $service = $compose['services'][$mode];
            self::assertIsArray($service);
            self::assertSame([$mode], $service['profiles']);
            self::assertSame("patrimeter-https $mode", $service['command']);
            self::assertSame(['80:8080', '443:8443'], $service['ports']);
            self::assertSame([$volume], $service['volumes']);
            self::assertSame(['CMD', 'patrimeter-https', 'check'], is_array($service['healthcheck']) ? $service['healthcheck']['test'] : null);
        }
    }

    /**
     * Services of the compose file, including those defined through an extension (x-…) anchor.
     *
     * @param array<mixed> $compose
     *
     * @return list<array<mixed>>
     */
    private function services(array $compose): array
    {
        $services = [];
        foreach ($compose as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if ($key === 'services') {
                foreach ($value as $service) {
                    if (is_array($service)) {
                        $services[] = $service;
                    }
                }
            } elseif (is_string($key) && str_starts_with($key, 'x-')) {
                $services[] = $value;
            }
        }

        return $services;
    }
}
