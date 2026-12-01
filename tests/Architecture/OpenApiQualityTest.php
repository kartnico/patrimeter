<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Quality rules of the API description (docs/openapi.yaml), the way an OpenAPI linter would check them, without any
 * new tool: OpenApiTest checks that the description matches the routes and the real answers; this one checks that a
 * client can rely on it. Every operation is named, tagged and summed up; every answer a client may get is documented
 * (401 and 429 everywhere, 403 for a write, 404 for an identifier, 415 and 422 for a body); errors follow RFC 9457;
 * every parameter is described; nothing in the components is left unused.
 */
final class OpenApiQualityTest extends TestCase
{
    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];
    private const array WRITES = ['post', 'put', 'patch', 'delete'];

    /** @return iterable<string, array{string}> */
    public static function descriptions(): iterable
    {
        yield 'français' => ['openapi.yaml'];
        yield 'english' => ['openapi.en.yaml'];
    }

    #[DataProvider('descriptions')]
    public function testEveryOperationIsNamedTaggedAndSummedUp(string $file): void
    {
        $spec = self::spec($file);
        $declaredTags = self::strings(array_column(self::list($spec['tags'] ?? []), 'name'));
        $ids = [];
        foreach (self::operations($spec) as $label => [$operation]) {
            $id = $operation['operationId'] ?? null;
            self::assertIsString($id, "$label : operationId");
            self::assertMatchesRegularExpression('/\A[a-z][A-Za-z]+\z/', $id, "$label : operationId en camelCase");
            self::assertNotContains($id, $ids, "$label : operationId en double");
            $ids[] = $id;
            self::assertIsString($operation['summary'] ?? null, "$label : summary");
            $tags = self::strings(self::list($operation['tags'] ?? []));
            self::assertNotEmpty($tags, "$label : tag");
            self::assertSame([], array_diff($tags, $declaredTags), "$label : tag non déclaré");
        }
    }

    #[DataProvider('descriptions')]
    public function testEveryAnswerAClientMayGetIsDocumented(string $file): void
    {
        foreach (self::operations(self::spec($file)) as $label => [$operation, $method, $path]) {
            $responses = self::map($operation['responses'] ?? []);
            $codes = array_map('strval', array_keys($responses));
            self::assertNotEmpty(array_filter($codes, static fn(string $code): bool => str_starts_with($code, '2')), "$label : réponse de succès");
            foreach (['401', '429'] as $code) {
                self::assertContains($code, $codes, "$label : $code");
            }
            if (in_array($method, self::WRITES, true)) {
                self::assertContains('403', $codes, "$label : 403 (portée d'écriture)");
                $security = self::list($operation['security'] ?? []);
                self::assertNotEmpty($security, "$label : portée patrimeter.write exigée");
                self::assertStringContainsString('patrimeter.write', (string) json_encode($security), $label);
            }
            if (str_contains($path, '{')) {
                self::assertContains('404', $codes, "$label : 404 pour un identifiant inconnu ou d'autrui");
            }
            if (isset($operation['requestBody'])) {
                $body = self::map($operation['requestBody']);
                self::assertTrue($body['required'] ?? false, "$label : corps obligatoire");
                self::assertSame(['application/json'], array_keys(self::map($body['content'] ?? [])), "$label : corps JSON");
                foreach (['415', '422'] as $code) {
                    self::assertContains($code, $codes, "$label : $code");
                }
            }
            foreach ($responses as $code => $response) {
                if ((int) $code >= 400) {
                    self::assertSame(1, preg_match('#^\#/components/responses/#', self::text(self::map($response)['$ref'] ?? null)), "$label : erreur $code partagée (RFC 9457)");
                }
            }
        }
    }

    #[DataProvider('descriptions')]
    public function testErrorsFollowRfc9457AndParametersAreDescribed(string $file): void
    {
        $spec = self::spec($file);
        $components = self::map($spec['components'] ?? []);
        foreach (self::map($components['responses'] ?? []) as $name => $response) {
            $content = self::map(self::map($response)['content'] ?? []);
            $name = (string) $name;
            if ($name === 'Unauthorized' || $name === 'Forbidden') {
                // Answers of the firewall (RFC 6750): their WWW-Authenticate header tells the client what to do.
                self::assertArrayHasKey('WWW-Authenticate', self::map(self::map($response)['headers'] ?? []), "$name : WWW-Authenticate");
                continue;
            }
            self::assertArrayHasKey('application/problem+json', $content, "$name : application/problem+json");
        }
        $parameters = self::map($components['parameters'] ?? []);
        foreach (self::operations($spec) as $label => [$operation]) {
            foreach (self::list($operation['parameters'] ?? []) as $parameter) {
                $parameter = self::map($parameter);
                if (isset($parameter['$ref'])) {
                    $parameter = self::map($parameters[basename(self::text($parameter['$ref']))] ?? []);
                }
                $name = self::text($parameter['name'] ?? null);
                self::assertIsString($parameter['description'] ?? null, "$label : paramètre $name décrit");
                self::assertArrayHasKey('schema', $parameter, "$label : schéma du paramètre $name");
            }
        }
    }

    #[DataProvider('descriptions')]
    public function testNothingInTheComponentsIsLeftUnused(string $file): void
    {
        $raw = (string) file_get_contents(__DIR__ . '/../../docs/' . $file);
        $components = self::map(self::spec($file)['components'] ?? []);
        foreach (['schemas', 'responses', 'parameters'] as $kind) {
            foreach (array_keys(self::map($components[$kind] ?? [])) as $name) {
                self::assertStringContainsString("#/components/$kind/$name\"", $raw, "$kind/$name inutilisé");
            }
        }
    }

    /** @return array<mixed> */
    private static function spec(string $file): array
    {
        $spec = Yaml::parseFile(__DIR__ . '/../../docs/' . $file);
        self::assertIsArray($spec);

        return $spec;
    }

    /**
     * @param array<mixed> $spec
     *
     * @return array<string, array{array<mixed>, string, string}> "METHOD /path" => operation, method, path
     */
    private static function operations(array $spec): array
    {
        $operations = [];
        foreach (self::map($spec['paths'] ?? []) as $path => $item) {
            foreach (self::map($item) as $method => $operation) {
                if (in_array($method, self::METHODS, true)) {
                    $operations[strtoupper($method) . ' ' . $path] = [self::map($operation), $method, (string) $path];
                }
            }
        }
        self::assertNotEmpty($operations);

        return $operations;
    }

    /** @return array<mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }

    /** @return list<mixed> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
