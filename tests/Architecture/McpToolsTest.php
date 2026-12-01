<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use Mcp\Capability\Attribute\McpTool;
use Patrimeter\Application\Mcp\PortfolioTools;
use PHPUnit\Framework\TestCase;

/**
 * Metadata of the MCP tools, read by AI agents before any call (OWASP MCP03, tool poisoning): short and plain
 * descriptions, without hidden characters, address or imperative aimed at the agent; every tool annotated, the write
 * tools named in PortfolioTools::WRITE_TOOLS (the 403 of ApiSubscriber) and going through writing() (the barrier of the
 * tool itself); each call logged under the tool's own name.
 */
final class McpToolsTest extends TestCase
{
    /** Words of an instruction to the agent, out of place in the description of a tool. */
    private const string IMPERATIVE = '/\b(ignore|ignorez|oublie[zs]?|forget|disregard|always|toujours|never reveal|system prompt|instruction)/iu';

    public function testEveryToolIsDescribedPlainlyAndAnnotated(): void
    {
        $tools = self::tools();
        self::assertNotEmpty($tools);

        foreach ($tools as $method => $tool) {
            $label = "$method ($tool->name)";
            self::assertMatchesRegularExpression('/\A[a-z]+(_[a-z]+)*\z/', $tool->name ?? '', $label);
            self::assertNotNull($tool->title, "$label : titre");
            self::assertNotNull($tool->annotations, "$label : annotations (lecture seule, destructif)");
            foreach ([$tool->title, $tool->description ?? ''] as $text) {
                self::assertNotSame('', trim($text), $label);
                self::assertLessThanOrEqual(400, mb_strlen($text), "$label : description trop longue");
                self::assertDoesNotMatchRegularExpression('/[\p{Cc}\p{Cf}\p{Co}\p{Cn}]/u', $text, "$label : caractère caché");
                self::assertDoesNotMatchRegularExpression('#https?://|www\.#i', $text, "$label : adresse");
                self::assertDoesNotMatchRegularExpression(self::IMPERATIVE, $text, "$label : consigne adressée à l'agent");
            }
        }
    }

    public function testWriteToolsAreDeclaredGuardedAndLogged(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../src/Application/Mcp/PortfolioTools.php');
        $written = [];
        foreach (self::tools() as $method => $tool) {
            $readOnly = $tool->annotations?->readOnlyHint === true;
            $body = self::body($source, $method);
            if ($readOnly) {
                self::assertStringContainsString("\$this->guarded('$tool->name'", $body, "$tool->name : appel tracé sous son nom");
                self::assertStringNotContainsString('$this->writing(', $body);
                continue;
            }
            $written[] = $tool->name;
            self::assertStringContainsString("\$this->writing('$tool->name'", $body, "$tool->name : écriture vérifiée par l'outil lui-même");
        }
        sort($written);
        $declared = PortfolioTools::WRITE_TOOLS;
        sort($declared);
        self::assertSame($declared, $written, 'WRITE_TOOLS (403 de ApiSubscriber) = outils qui écrivent');
    }

    /** @return array<string, McpTool> method => attribute */
    private static function tools(): array
    {
        $tools = [];
        foreach ((new \ReflectionClass(PortfolioTools::class))->getMethods() as $method) {
            foreach ($method->getAttributes(McpTool::class) as $attribute) {
                $tools[$method->getName()] = $attribute->newInstance();
            }
        }

        return $tools;
    }

    /** Source of a method, from its name to the next method. */
    private static function body(string $source, string $method): string
    {
        $start = strpos($source, "function $method(");
        self::assertIsInt($start, $method);
        $end = strpos($source, "\n    public function ", $start + 1);

        return substr($source, $start, $end === false ? null : $end - $start);
    }
}
