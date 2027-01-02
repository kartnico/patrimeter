<?php

declare(strict_types=1);

namespace Patrimeter\Http;

use Patrimeter\Translation\FrenchSpacing;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reference of the REST API served by the instance itself (ApiReferenceController), read from the OpenAPI description
 * it ships with: docs/openapi.yaml in French, docs/openapi.en.yaml in English. It thus matches the installed version
 * and needs no Internet access. Same reading as documentation/openapi_reference.py, which writes the page of the online
 * documentation, prepared here for a template without logic. Of Markdown, the descriptions only use paragraphs,
 * `code` and **bold**: nothing else is read.
 *
 * @phpstan-type Text list<array{text: string, code: bool, strong: bool}>
 * @phpstan-type Words array{or: string, null: string, list: string, to: string, separator: string}
 * @phpstan-type Type list<array{text: string, schema: ?string}>
 * @phpstan-type Operation array{id: string, method: string, path: string, summary: string, description: list<Text>,
 *     scopes: list<string>, parameters: list<array{name: string, in: string, type: Type, description: Text}>,
 *     body: ?Type, body_example: ?string, responses: list<array{status: string, description: Text, type: ?Type}>,
 *     examples: list<array{status: string, json: string}>}
 * @phpstan-type Reference array{title: string, version: string, openapi: string, description: list<Text>,
 *     base_url: string, schemes: list<array{name: string, description: Text, scopes: list<array{scope: string,
 *     description: string}>}>, sections: list<array{name: string, description: Text, operations: list<Operation>}>,
 *     schemas: list<array{name: string, description: Text, fields: list<array{name: string, type: Type,
 *     required: bool, description: Text}>, type: Type, pattern: ?string}>}
 */
final class ApiReference
{
    /** Description of each language, downloadable as it is. */
    public const array FILES = ['fr' => 'openapi.yaml', 'en' => 'openapi.en.yaml'];

    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/docs')]
        private readonly string $directory,
        private readonly TranslatorInterface $translator,
    ) {}

    /** Absolute path of the description of a language (French if the language has none). */
    public function file(string $locale): string
    {
        return $this->directory . '/' . (self::FILES[$locale] ?? self::FILES['fr']);
    }

    /**
     * @param string $origin address of this instance (PublicUrl::base()), in place of the {origin} of the description
     *
     * @return Reference
     */
    public function of(string $locale, string $origin): array
    {
        $spec = self::map(Yaml::parse(FrenchSpacing::of((string) file_get_contents($this->file($locale)), $locale)));
        $words = $this->words($locale);
        $info = self::map($spec['info'] ?? null);
        $components = self::map($spec['components'] ?? null);

        $schemes = [];
        foreach (self::maps($components['securitySchemes'] ?? null) as $name => $scheme) {
            $scopes = [];
            foreach (self::maps($scheme['flows'] ?? null) as $flow) {
                foreach (self::texts($flow['scopes'] ?? null) as $scope => $description) {
                    $scopes[] = ['scope' => (string) $scope, 'description' => $description];
                }
            }
            $schemes[] = ['name' => (string) $name, 'description' => self::inline(self::text($scheme['description'] ?? '')), 'scopes' => $scopes];
        }

        $sections = [];
        foreach (self::maps($spec['tags'] ?? null) as $tag) {
            $name = self::text($tag['name'] ?? '');
            $operations = [];
            foreach (self::maps($spec['paths'] ?? null) as $path => $item) {
                foreach (self::METHODS as $method) {
                    $operation = self::map($item[$method] ?? null);
                    if ($operation !== [] && in_array($name, self::items($operation['tags'] ?? null), true)) {
                        $operations[] = $this->operation($method, (string) $path, $operation, self::items($item['parameters'] ?? null), $spec, $words);
                    }
                }
            }
            if ($operations !== []) {
                $sections[] = ['name' => $name, 'description' => self::inline(self::text($tag['description'] ?? '')), 'operations' => $operations];
            }
        }

        $schemas = [];
        foreach (self::maps($components['schemas'] ?? null) as $name => $schema) {
            $schemas[] = [
                'name' => (string) $name,
                'description' => self::inline(self::text($schema['description'] ?? '')),
                'fields' => $this->fields($schema, $words),
                'type' => $this->typeOf($schema, $words),
                'pattern' => isset($schema['pattern']) ? self::text($schema['pattern']) : null,
            ];
        }

        return [
            'title' => self::text($info['title'] ?? ''),
            'version' => self::text($info['version'] ?? ''),
            'openapi' => self::text($spec['openapi'] ?? ''),
            'description' => self::paragraphs(self::text($info['description'] ?? '')),
            'base_url' => str_replace('{origin}', rtrim($origin, '/'), self::text(self::map(self::items($spec['servers'] ?? null)[0] ?? null)['url'] ?? '')),
            'schemes' => $schemes,
            'sections' => $sections,
            'schemas' => $schemas,
        ];
    }

    /**
     * @param array<array-key, mixed> $operation
     * @param list<mixed> $pathParameters
     * @param array<array-key, mixed> $spec
     * @param Words $words
     *
     * @return Operation
     */
    private function operation(string $method, string $path, array $operation, array $pathParameters, array $spec, array $words): array
    {
        $scopes = [];
        foreach (self::maps($operation['security'] ?? $spec['security'] ?? null) as $requirement) {
            array_push($scopes, ...array_values(self::texts($requirement['oauth'] ?? null)));
        }

        $resolve = static fn(mixed $node): array => self::resolve($node, $spec);
        $parameters = [];
        foreach (array_map($resolve, [...$pathParameters, ...self::items($operation['parameters'] ?? null)]) as $parameter) {
            $parameters[] = [
                'name' => self::text($parameter['name'] ?? ''),
                'in' => self::text($parameter['in'] ?? ''),
                'type' => $this->typeOf(self::map($parameter['schema'] ?? null), $words),
                'description' => self::inline(self::text($parameter['description'] ?? '')),
            ];
        }

        $body = self::map(self::map(self::map($operation['requestBody'] ?? null)['content'] ?? null)['application/json'] ?? null);

        $responses = [];
        $examples = [];
        foreach (array_map($resolve, self::map($operation['responses'] ?? null)) as $status => $response) {
            $content = self::map($response['content'] ?? null);
            $media = self::map($content === [] ? null : reset($content));
            $responses[] = [
                'status' => (string) $status,
                'description' => self::inline(self::text($response['description'] ?? '')),
                'type' => isset($media['schema']) ? $this->typeOf(self::map($media['schema']), $words) : null,
            ];
            // Every success answer has its example (ci/vacuum/ruleset.yaml).
            if (str_starts_with((string) $status, '2') && array_key_exists('example', $media)) {
                $examples[] = ['status' => (string) $status, 'json' => self::json($media['example'])];
            }
        }

        return [
            'id' => strtolower($method) . '-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($path)), '-'),
            'method' => strtoupper($method),
            'path' => $path,
            'summary' => self::text($operation['summary'] ?? ''),
            'description' => self::paragraphs(self::text($operation['description'] ?? '')),
            'scopes' => $scopes,
            'parameters' => $parameters,
            'body' => isset($body['schema']) ? $this->typeOf(self::map($body['schema']), $words) : null,
            'body_example' => array_key_exists('example', $body) ? self::json($body['example']) : null,
            'responses' => $responses,
            'examples' => $examples,
        ];
    }

    /**
     * Fields of an object schema; a schema it extends (allOf) is a row without name: all of that schema's fields.
     *
     * @param array<array-key, mixed> $schema
     * @param Words $words
     *
     * @return list<array{name: string, type: Type, required: bool, description: Text}>
     */
    private function fields(array $schema, array $words): array
    {
        $fields = [];
        foreach (isset($schema['allOf']) ? self::maps($schema['allOf']) : [$schema] as $part) {
            if (isset($part['$ref'])) {
                $fields[] = ['name' => '', 'type' => $this->typeOf($part, $words), 'required' => false, 'description' => []];
                continue;
            }
            $required = self::items($part['required'] ?? null);
            foreach (self::maps($part['properties'] ?? null) as $name => $field) {
                $fields[] = [
                    'name' => (string) $name,
                    'type' => $this->typeOf($field, $words),
                    'required' => in_array($name, $required, true),
                    'description' => self::inline(self::text($field['description'] ?? '')),
                ];
            }
        }

        return $fields;
    }

    /**
     * Readable type of a schema, a named schema being a link to its description.
     *
     * @param array<array-key, mixed> $schema
     * @param Words $words
     *
     * @return Type
     */
    private function typeOf(array $schema, array $words): array
    {
        if (isset($schema['$ref'])) {
            $name = self::refName(self::text($schema['$ref']));

            return [['text' => $name, 'schema' => $name]];
        }
        foreach (['oneOf' => $words['or'], 'allOf' => '+'] as $key => $separator) {
            if (isset($schema[$key])) {
                $parts = [];
                foreach (array_values(self::maps($schema[$key])) as $index => $part) {
                    if ($index > 0) {
                        $parts[] = ['text' => " $separator ", 'schema' => null];
                    }
                    array_push($parts, ...$this->typeOf($part, $words));
                }

                return $parts;
            }
        }
        // A type is a name, or a list of names (["string", "null"]).
        $kinds = self::texts($schema['type'] ?? null);
        if ($kinds !== []) {
            $kinds = array_map(static fn(string $one): string => $one === 'null' ? $words['null'] : $one, $kinds);

            return [['text' => implode(' ' . $words['or'] . ' ', $kinds), 'schema' => null]];
        }
        $kind = self::text($schema['type'] ?? null);
        if ($kind === 'array') {
            return [['text' => $words['list'] . ' ', 'schema' => null], ...$this->typeOf(self::map($schema['items'] ?? null), $words)];
        }
        if ($kind === 'null') {
            return [['text' => $words['null'], 'schema' => null]];
        }
        $details = [];
        if (isset($schema['enum'])) {
            $details[] = implode(', ', array_map(self::text(...), self::items($schema['enum'])));
        }
        if (isset($schema['format'])) {
            $details[] = self::text($schema['format']);
        }
        if (isset($schema['minimum']) || isset($schema['maximum'])) {
            $details[] = self::text($schema['minimum'] ?? '…') . ' ' . $words['to'] . ' ' . self::text($schema['maximum'] ?? '…');
        }
        return [['text' => ($kind === '' ? 'object' : $kind) . ($details === [] ? '' : ' (' . implode($words['separator'], $details) . ')'), 'schema' => null]];
    }

    /**
     * Words that join the types, in the language of the description.
     *
     * @return Words
     */
    private function words(string $locale): array
    {
        return [
            'or' => $this->translator->trans('ou', locale: $locale),
            'null' => $this->translator->trans('nul', locale: $locale),
            'list' => $this->translator->trans('liste de', locale: $locale),
            'to' => $this->translator->trans('à', locale: $locale),
            'separator' => $this->translator->trans(' ; ', locale: $locale),
        ];
    }

    /**
     * Paragraphs of a description, separated by an empty line.
     *
     * @return list<Text>
     */
    private static function paragraphs(string $text): array
    {
        $paragraphs = [];
        foreach (self::split('/\n\s*\n/', trim($text)) as $paragraph) {
            if (trim($paragraph) !== '') {
                $paragraphs[] = self::inline($paragraph);
            }
        }

        return $paragraphs;
    }

    /**
     * Text with its `code` and **bold** parts, on one line.
     *
     * @return Text
     */
    private static function inline(string $text): array
    {
        $parts = [];
        foreach (self::split('/(`[^`]+`|\*\*[^*]+\*\*)/', trim((string) preg_replace('/\s+/', ' ', $text)), parts: true) as $part) {
            $code = str_starts_with($part, '`') && str_ends_with($part, '`') && strlen($part) > 1;
            $strong = !$code && str_starts_with($part, '**') && str_ends_with($part, '**') && strlen($part) > 3;
            $parts[] = ['text' => $code ? substr($part, 1, -1) : ($strong ? substr($part, 2, -2) : $part), 'code' => $code, 'strong' => $strong];
        }

        return $parts;
    }

    /**
     * Element itself, or the one its $ref names in the description.
     *
     * @param array<array-key, mixed> $spec
     *
     * @return array<array-key, mixed>
     */
    private static function resolve(mixed $node, array $spec): array
    {
        $node = self::map($node);
        for ($depth = 0; isset($node['$ref']) && $depth < 8; ++$depth) {
            $target = $spec;
            foreach (array_slice(explode('/', self::text($node['$ref'])), 1) as $key) {
                $target = self::map($target[$key] ?? null);
            }
            $node = $target;
        }

        return $node;
    }

    /**
     * @param non-empty-string $pattern
     * @param bool $parts keep the separators, as parts of their own, and drop the empty parts
     *
     * @return list<string>
     */
    private static function split(string $pattern, string $text, bool $parts = false): array
    {
        $parts = $parts ? preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) : preg_split($pattern, $text);

        return $parts === false ? [] : $parts;
    }

    private static function refName(string $ref): string
    {
        $position = strrpos($ref, '/');

        return $position === false ? $ref : substr($ref, $position + 1);
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return array<array-key, mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return array<array-key, array<array-key, mixed>> */
    private static function maps(mixed $value): array
    {
        return array_map(self::map(...), self::map($value));
    }

    /** @return array<array-key, string> */
    private static function texts(mixed $value): array
    {
        return array_map(self::text(...), self::map($value));
    }

    /** @return list<mixed> */
    private static function items(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? 'true' : 'false',
            default => '',
        };
    }
}
