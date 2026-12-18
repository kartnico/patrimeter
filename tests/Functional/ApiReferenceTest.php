<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Http\ApiAvailability;
use Patrimeter\Tests\Support\FunctionalTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Yaml\Yaml;

/**
 * Reference of the REST API served by the instance from the OpenAPI description it ships with, in the language of the
 * page, and that description to download: readable without Internet access, and only while the REST API is enabled.
 */
final class ApiReferenceTest extends FunctionalTestCase
{
    private const string PAGE = '/securite/agents-ia/reference-api';

    public function testEveryOperationOfTheDescriptionIsOnThePage(): void
    {
        $this->logIn();
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'http://localhost/api/v1', 'adresse de base de ce serveur');
        $titles = $crawler->filter('.api-operation h3')->each(static fn(Crawler $title): string => (string) preg_replace('/\s+/', ' ', trim($title->text())));
        $expected = [];
        foreach (self::description('openapi.yaml')['paths'] as $path => $item) {
            foreach (array_intersect(['get', 'post', 'put', 'patch', 'delete'], array_keys($item)) as $method) {
                $expected[] = strtoupper($method) . " $path";
            }
        }
        sort($expected);
        sort($titles);
        self::assertSame($expected, $titles, 'chaque opération, une seule fois');

        $ids = $crawler->filter('[id]')->each(static fn(Crawler $node): string => (string) $node->attr('id'));
        self::assertSame(array_unique($ids), $ids, 'identifiants uniques');
        // Every link to a schema leads to its description on the page.
        foreach ($crawler->filter('a[href^="#schema-"]')->each(static fn(Crawler $link): string => (string) $link->attr('href')) as $href) {
            self::assertCount(1, $crawler->filter($href), "$href décrit sur la page");
        }
        self::assertCount(1, $crawler->filter('a[href="' . self::PAGE . '/openapi.yaml"][download]'));
        self::assertCount(1, $crawler->filter('a[href="' . self::PAGE . '/openapi.en.yaml"][download]'));
        self::assertStringContainsString('ce n\'est pas un conseil en investissement', $crawler->filter('main')->text(), 'rappel des défis, tiré de la description');
    }

    public function testTheEnglishPageReadsTheEnglishDescription(): void
    {
        $this->logIn();
        $this->client->request('GET', self::PAGE, server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', self::description('openapi.en.yaml')['info']['title']);
        self::assertSelectorTextContains('main', 'Base address');
    }

    public function testTheDescriptionsDownloadAsTheyAre(): void
    {
        $this->logIn();
        foreach (['openapi.yaml', 'openapi.en.yaml'] as $file) {
            $this->client->request('GET', self::PAGE . "/$file");

            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'application/yaml; charset=utf-8');
            self::assertResponseHeaderSame('Content-Disposition', "attachment; filename=$file");
            self::assertSame(file_get_contents(\dirname(__DIR__, 2) . "/docs/$file"), $this->client->getInternalResponse()->getContent());
        }
    }

    public function testTheAgentsTabLinksToIt(): void
    {
        $this->logIn();
        $crawler = $this->client->request('GET', '/securite/agents-ia');

        self::assertCount(1, $crawler->filter('a[href="' . self::PAGE . '"]'));
    }

    public function testNeitherPageNorLinkWithoutTheRestApi(): void
    {
        self::getContainer()->set(ApiAvailability::class, new ApiAvailability(false, true));
        $this->logIn();

        $crawler = $this->client->request('GET', '/securite/agents-ia');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('a[href="' . self::PAGE . '"]'));
        $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::PAGE . '/openapi.yaml');
        self::assertResponseStatusCodeSame(404);
    }

    /** @return array{info: array{title: string}, paths: array<string, array<string, mixed>>} */
    private static function description(string $file): array
    {
        $description = Yaml::parseFile(\dirname(__DIR__, 2) . "/docs/$file");
        self::assertIsArray($description);
        self::assertIsArray($description['info'] ?? null);
        self::assertIsString($description['info']['title'] ?? null);
        self::assertIsArray($description['paths'] ?? null);

        /** @var array{info: array{title: string}, paths: array<string, array<string, mixed>>} $description */
        return $description;
    }
}
