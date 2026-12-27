<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Functional;

use Patrimeter\Http\AgentShortcuts;
use Patrimeter\Http\ApiAvailability;
use Patrimeter\Http\ApiService;
use Patrimeter\Http\PublicUrl;
use Patrimeter\Security\Api\ApiResource;
use Patrimeter\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;

/**
 * REST API and MCP service, disabled by default (API_ENABLED, MCP_ENABLED): a disabled service answers 404 on all its
 * addresses, and the OAuth server and the personal tokens only exist if one of the two is enabled. The tests enable
 * both (.env.test); these ones disable them in turn.
 */
final class ApiAvailabilityTest extends FunctionalTestCase
{
    /** @return iterable<string, array{bool, bool, string, bool}> API, MCP, address, served */
    public static function paths(): iterable
    {
        foreach ([[false, false], [true, false], [false, true], [true, true]] as [$api, $mcp]) {
            $label = ($api ? 'API' : 'sans API') . ', ' . ($mcp ? 'MCP' : 'sans MCP');
            yield "$label : API" => [$api, $mcp, '/api/v1/me', $api];
            yield "$label : métadonnées de l'API" => [$api, $mcp, '/.well-known/oauth-protected-resource/api', $api];
            yield "$label : MCP" => [$api, $mcp, '/mcp', $mcp];
            yield "$label : métadonnées du MCP" => [$api, $mcp, '/.well-known/oauth-protected-resource/mcp', $mcp];
            yield "$label : serveur OAuth" => [$api, $mcp, '/.well-known/oauth-authorization-server', $api || $mcp];
            yield "$label : jeton OAuth" => [$api, $mcp, '/oauth/token', $api || $mcp];
            yield "$label : jetons personnels" => [$api, $mcp, '/securite/jetons/3/retirer', $api || $mcp];
            yield "$label : onglet Agents IA" => [$api, $mcp, '/securite/agents-ia', $api || $mcp];
            yield "$label : référence de l'API" => [$api, $mcp, '/securite/agents-ia/reference-api', $api];
            yield "$label : description OpenAPI" => [$api, $mcp, '/securite/agents-ia/reference-api/openapi.en.yaml', $api];
            // Decoded as the router and the firewalls decode them: the same addresses.
            yield "$label : API, adresse encodée" => [$api, $mcp, '/%61pi/v1/me', $api];
            yield "$label : API, barre oblique encodée" => [$api, $mcp, '/api%2Fv1/me', $api];
            yield "$label : MCP, adresse encodée" => [$api, $mcp, '/%6Dcp', $mcp];
            yield "$label : serveur OAuth, adresse encodée" => [$api, $mcp, '/%6Fauth/register', $api || $mcp];
            yield "$label : jetons personnels, adresse encodée" => [$api, $mcp, '/securite/%6Aetons', $api || $mcp];
        }
        yield 'pages ordinaires' => [false, false, '/connexion', true];
        yield 'adresse voisine' => [false, false, '/apiculture', true];
        yield 'adresse voisine encodée' => [false, false, '/%61piculture', true];
        yield 'adresse voisine du MCP' => [false, false, '/mcpx', true];
    }

    #[DataProvider('paths')]
    public function testPathsFollowTheSwitches(bool $api, bool $mcp, string $path, bool $served): void
    {
        self::assertSame($served, (new ApiAvailability($api, $mcp))->allows(ApiService::ofPath($path)));
    }

    /** @return iterable<string, array{bool, bool}> API, MCP */
    public static function switches(): iterable
    {
        yield 'sans API ni MCP' => [false, false];
        yield 'API seule' => [true, false];
        yield 'MCP seul' => [false, true];
        yield 'API et MCP' => [true, true];
    }

    /**
     * Regression (3.10.1): an encoded address ("/%6Dcp") reached the routes of a disabled service, and even the OAuth
     * client registration with both disabled, because the check read the raw path and the router the decoded one.
     */
    #[DataProvider('switches')]
    public function testEncodedAddressesFollowTheSwitches(bool $api, bool $mcp): void
    {
        self::getContainer()->set(ApiAvailability::class, new ApiAvailability($api, $mcp));

        foreach ([
            ['GET', '/%61pi/v1/me', $api],
            ['GET', '/api%2Fv1/me', $api],
            ['GET', '/.well-known/oauth-protected-resource/%61pi', $api],
            ['POST', '/%6Dcp', $mcp],
            ['GET', '/.well-known/oauth-protected-resource/%6Dcp', $mcp],
            ['GET', '/.well-known/%6Fauth-authorization-server', $api || $mcp],
            ['POST', '/%6Fauth/register', $api || $mcp],
        ] as [$method, $path, $served]) {
            $this->client->request($method, $path, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
            $status = $this->client->getResponse()->getStatusCode();
            self::assertSame($served, $status !== 404, "$method $path : $status");
        }
        // An ordinary page is not concerned.
        $this->client->request('GET', '/%63onnexion');
        self::assertResponseIsSuccessful();
    }

    public function testDisabledServicesAnswerNotFoundAndHideTokens(): void
    {
        self::getContainer()->set(ApiAvailability::class, new ApiAvailability(false, false));

        $this->client->request('GET', '/api/v1/me');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/mcp', [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/.well-known/oauth-authorization-server');
        self::assertResponseStatusCodeSame(404);

        $this->logIn();
        $crawler = $this->client->request('GET', '/securite');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextNotContains('main', 'API et applications');
        self::assertSelectorTextNotContains('main', 'agents IA');
        self::assertSame([], $crawler->filter('a[href="/securite/agents-ia"]')->each(static fn($link): string => $link->text()), 'ni onglet ni entrée de menu');
        $this->client->request('GET', '/securite/agents-ia');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/securite/%61gents-ia');
        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyTheMcpServiceIsAnnounced(): void
    {
        self::getContainer()->set(ApiAvailability::class, new ApiAvailability(false, true));
        $this->logIn();

        $crawler = $this->client->request('GET', '/securite/agents-ia');

        self::assertSelectorTextContains('main', 'Sur ce serveur, seul le service MCP est activé.');
        self::assertSame(['Adresse du service MCP'], $crawler->filter('main dt')->each(static fn($term): string => $term->text()), 'adresse du MCP seulement');
        self::assertSelectorTextContains('main dd code', 'http://localhost/mcp');
        // Copy button next to each address, hidden until app.js finds a clipboard it may write to.
        $button = $crawler->filter('main dd button[data-copy]');
        self::assertCount(1, $button);
        self::assertSame('mcp-url', $button->attr('data-copy'));
        self::assertSame('http://localhost/mcp', trim($crawler->filter('#mcp-url')->text()));
        self::assertNotNull($button->attr('hidden'));
        self::assertSame('Copier l\'adresse du service MCP', $button->attr('aria-label'));
        self::assertSelectorExists('a[href="https://docs.patrimeter.fr/fr/utilisation/api/"]');
        $this->client->request('GET', '/api/v1/me');
        self::assertResponseStatusCodeSame(404);
    }
    public function testTheAgentsTabGivesExamplesForTheMcpServiceOfThisInstance(): void
    {
        $this->logIn();

        $crawler = $this->client->request('GET', '/securite/agents-ia');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Claude Code', 'Vibe Code (Mistral)', 'GitHub Copilot', 'Hermes Agent (Nous Research)'],
            $crawler->filter('details.agent-example > summary')->each(static fn($summary): string => $summary->text()),
        );
        $examples = $crawler->filter('.agent-examples pre code')->each(static fn($code): string => $code->text());
        self::assertCount(7, $examples);
        foreach ($examples as $example) {
            self::assertTrue(str_contains($example, 'http://localhost/mcp') || str_contains($example, 'PATRIMETER_TOKEN'), $example);
        }
        // Every example has its copy button, an icon in the corner of its block of code named for screen readers, and
        // no token of any kind is ever written in the page.
        $buttons = $crawler->filter('.agent-examples .code-block > pre + button.code-copy[data-copy][hidden]');
        self::assertCount(7, $buttons);
        self::assertCount(7, $crawler->filter('.agent-examples button[data-copy]'), 'no other copy button');
        foreach ($buttons as $button) {
            self::assertInstanceOf(\DOMElement::class, $button);
            self::assertStringStartsWith('Copier ', $button->getAttribute('aria-label'));
            self::assertSame('Copier', $button->getAttribute('title'));
            self::assertSame('', trim($button->textContent), 'an icon, no text');
        }
        self::assertCount(14, $crawler->filter('.agent-examples .code-copy svg.icon[aria-hidden="true"]'), 'copy and tick icons');
        self::assertDoesNotMatchRegularExpression('/' . \Patrimeter\Security\Api\ApiTokens::PATTERN . '/', $this->body());
        self::assertSelectorExists('a[rel="help"][href="https://docs.patrimeter.fr/fr/utilisation/api/"]');
    }

    /** One link per agent whose publisher documents one, with the address of this instance in it; a window for each of the others. */
    public function testTheAgentsTabAddsThisInstanceToAnAgent(): void
    {
        self::getContainer()->set(AgentShortcuts::class, new AgentShortcuts(new ApiResource(new PublicUrl(self::getContainer()->get(RouterInterface::class), 'https://patrimoine.example.org'))));
        $this->logIn();

        $crawler = $this->client->request('GET', '/securite/agents-ia');

        self::assertSame([
            'Claude, Anthropic' => 'https',
            'ChatGPT, OpenAI' => 'agent-chatgpt',
            'Vibe, Mistral' => 'agent-vibe',
            'Lumo, Proton' => 'agent-lumo',
            'Codex, OpenAI' => 'agent-codex',
            'VS Code, GitHub Copilot' => 'vscode',
            'Cursor, Éditeur de code' => 'cursor',
        ], self::choices($crawler));
        self::assertSame(['agent-lumo', 'agent-codex', 'agent-chatgpt', 'agent-vibe'], self::windows($crawler));
        $claude = $crawler->filter('.agent-shortcuts a')->first();
        self::assertStringEndsWith('&connectorUrl=https%3A%2F%2Fpatrimoine.example.org%2Fmcp', (string) $claude->attr('href'));
        self::assertSame(['_blank', 'noopener noreferrer'], [$claude->attr('target'), $claude->attr('rel')]);
        self::assertSelectorTextContains('main', 'Ces agents se connectent depuis Internet, où votre serveur doit être joignable.');

        // The window of an agent without such a link: its page, opened by a link that copies the address as well (app.js).
        foreach (['chatgpt' => ['ChatGPT', 'https://chatgpt.com/plugins'], 'vibe' => ['Vibe', 'https://chat.mistral.ai/connections']] as $id => [$agent, $page]) {
            $link = $crawler->filter("#agent-$id ol > li:first-child > a");
            self::assertSelectorTextSame("#agent-$id-title", "Ajouter à $agent");
            self::assertSame([$page, '_blank', 'noopener noreferrer'], [$link->attr('href'), $link->attr('target'), $link->attr('rel')]);
            self::assertSame(["Ouvrir $agent", "Copier et ouvrir $agent"], [$link->text(), $link->attr('data-copy-label')]);
            self::assertSelectorTextSame('#' . $link->attr('data-copy'), 'http://localhost/mcp');
        }
    }

    /** Agents that connect from their publisher's servers cannot reach the address of the tests: said, rather than links that lead nowhere. */
    public function testOnlineAgentsAreNotOfferedToAnInstanceTheyCannotReach(): void
    {
        $this->logIn();

        $crawler = $this->client->request('GET', '/securite/agents-ia');

        self::assertSame(['agent-lumo', 'agent-codex', 'vscode', 'cursor'], array_values(self::choices($crawler)));
        self::assertSame(['agent-lumo', 'agent-codex'], self::windows($crawler));
        self::assertSelectorTextContains('main', 'Il leur faut une adresse publique en HTTPS, que ce serveur n\'a pas.');
        self::assertSelectorTextSame('#agent-lumo pre code', 'http://localhost/mcp');
        self::assertSelectorTextSame('#agent-codex pre code', 'codex mcp add patrimeter --url http://localhost/mcp');
    }

    public function testNoMcpExampleWhenOnlyTheRestApiIsEnabled(): void
    {
        self::getContainer()->set(ApiAvailability::class, new ApiAvailability(true, false));
        $this->logIn();

        $this->client->request('GET', '/securite/agents-ia');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.agent-examples');
        self::assertSelectorNotExists('.agent-shortcuts');
    }

    /** @return array<string, string> what each card says => window it opens, or scheme of its link */
    private static function choices(Crawler $crawler): array
    {
        return array_column($crawler->filter('.agent-shortcuts .welcome-choice')->each(static fn(Crawler $choice): array => [
            $choice->filter('strong')->text() . ', ' . $choice->filter('.small')->text(),
            $choice->attr('popovertarget') ?? (string) strstr((string) $choice->attr('href'), ':', true),
        ]), 1, 0);
    }

    /** @return list<string> identifiers of the windows of the page */
    private static function windows(Crawler $crawler): array
    {
        return $crawler->filter('.dialog[popover]')->each(static fn(Crawler $window): string => (string) $window->attr('id'));
    }
}
