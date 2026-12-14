<?php

declare(strict_types=1);

namespace Patrimeter\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

/**
 * The rules of .gitlab-ci.yml evaluated for the variables of a pipeline (the subset of expressions the file uses), to
 * check which jobs each kind of pipeline starts (RenovatePipelineTest, SupplyChainPipelineTest).
 */
final class CiPipeline
{
    /**
     * Jobs of .gitlab-ci.yml that a pipeline with these variables starts, sorted.
     *
     * @param array<string, string> $variables
     *
     * @return list<string>
     */
    public static function runningJobs(array $variables): array
    {
        $ci = Yaml::parseFile(__DIR__ . '/../../.gitlab-ci.yml', Yaml::PARSE_CUSTOM_TAGS);
        Assert::assertIsArray($ci);
        $variables += ['CI_DEFAULT_BRANCH' => 'main'];
        foreach (is_array($ci['variables'] ?? null) ? $ci['variables'] : [] as $name => $value) {
            if (is_string($name) && is_string($value) && !isset($variables[$name])) {
                $variables[$name] = $value;
            }
        }
        $running = [];
        foreach ($ci as $name => $job) {
            if (!is_string($name) || str_starts_with($name, '.') || !is_array($job) || !isset($job['stage']) && !isset($job['script']) && !isset($job['extends'])
                || in_array($name, ['workflow', 'include', 'stages', 'variables', 'default'], true)) {
                continue;
            }
            $rules = self::rules($ci, $job);
            if ($rules === null || self::runs($rules, $variables)) {
                $running[] = $name;
            }
        }
        sort($running);

        return $running;
    }

    /**
     * Rules of a job, references resolved, inherited through "extends" when it has none; null: no rules (always runs).
     *
     * @param array<mixed> $ci
     * @param array<mixed> $job
     *
     * @return list<array<mixed>>|null
     */
    private static function rules(array $ci, array $job): ?array
    {
        if (array_key_exists('rules', $job)) {
            return self::expand($ci, $job['rules']);
        }
        $parents = is_string($job['extends'] ?? null) ? [$job['extends']] : (is_array($job['extends'] ?? null) ? $job['extends'] : []);
        foreach (array_reverse($parents) as $parent) {
            if (is_string($parent) && is_array($ci[$parent] ?? null)) {
                $rules = self::rules($ci, $ci[$parent]);
                if ($rules !== null) {
                    return $rules;
                }
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $ci
     *
     * @return list<array<mixed>>
     */
    private static function expand(array $ci, mixed $rules): array
    {
        if ($rules instanceof TaggedValue) {
            $rules = [$rules];
        }
        $expanded = [];
        foreach (is_array($rules) ? $rules : [] as $rule) {
            if ($rule instanceof TaggedValue && $rule->getTag() === 'reference') {
                $path = $rule->getValue();
                Assert::assertIsArray($path);
                $target = $ci;
                foreach ($path as $key) {
                    Assert::assertIsArray($target);
                    if (!is_string($key) && !is_int($key)) {
                        Assert::fail('!reference path of names expected');
                    }
                    $target = $target[$key] ?? null;
                }
                $expanded = [...$expanded, ...self::expand($ci, $target)];
            } elseif (is_array($rule)) {
                $expanded[] = $rule;
            }
        }

        return $expanded;
    }

    /**
     * First matching rule decides: "never" excludes; no rule matching: the job does not run.
     *
     * @param list<array<mixed>>    $rules
     * @param array<string, string> $variables
     */
    private static function runs(array $rules, array $variables): bool
    {
        foreach ($rules as $rule) {
            $if = $rule['if'] ?? null;
            // On a pipeline without push (schedule), GitLab evaluates "changes" as true.
            $matches = is_string($if) ? self::condition($if, $variables) : true;
            if ($matches) {
                return ($rule['when'] ?? 'on_success') !== 'never';
            }
        }

        return false;
    }

    /** @param array<string, string> $variables */
    private static function condition(string $expression, array $variables): bool
    {
        foreach (explode('||', $expression) as $alternative) {
            $all = true;
            foreach (explode('&&', $alternative) as $atom) {
                $all = $all && self::atom(trim($atom), $variables);
            }
            if ($all) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, string> $variables */
    private static function atom(string $atom, array $variables): bool
    {
        $value = static fn(string $name): ?string => $variables[ltrim($name, '$')] ?? null;
        if (preg_match('/^(\$\w+) =~ (\/.+\/)$/', $atom, $regex) === 1) {
            return preg_match($regex[2], $value($regex[1]) ?? '') === 1;
        }
        if (preg_match('/^(\$\w+)\s*(==|!=)\s*(.+)$/', $atom, $match) === 1) {
            $left = $value($match[1]);
            $right = trim($match[3]);
            $right = $right === 'null' ? null : (str_starts_with($right, '$') ? $value($right) : trim($right, '"\''));
            $equal = $right === null ? ($left === null) : ($left === $right);

            return $match[2] === '==' ? $equal : !$equal;
        }
        Assert::assertMatchesRegularExpression('/^\$\w+$/', $atom, "expression not understood by the test: $atom");

        return ($value($atom) ?? '') !== '';
    }
}
