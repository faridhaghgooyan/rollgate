<?php

declare(strict_types=1);

namespace Rollgate;

use Rollgate\Exception\InvalidFlagException;

/**
 * Reads and writes flagd flag definition files ({"flags": {...}}).
 *
 * Shared targeting under "$evaluators" is inlined wherever a flag refers to
 * it with {"$ref": "name"}, so stored flags are self-contained.
 */
final class FlagdDocument
{
    public const SCHEMA = 'https://flagd.dev/schema/v0/flags.json';

    /**
     * @return array<string, Flag> keyed by flag key
     */
    public static function parse(string $json): array
    {
        try {
            $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidFlagException('The flag file is not valid JSON: '.$e->getMessage(), 0, $e);
        }
        if (!is_array($document) || !isset($document['flags']) || !is_array($document['flags'])) {
            throw new InvalidFlagException('The flag file needs a top-level "flags" object.');
        }
        $evaluators = $document['$evaluators'] ?? [];
        if (!is_array($evaluators)) {
            throw new InvalidFlagException('"$evaluators" must be an object.');
        }

        $flags = [];
        foreach ($document['flags'] as $key => $definition) {
            if (!is_array($definition)) {
                throw new InvalidFlagException(sprintf('Flag "%s" must be an object.', $key));
            }
            if (isset($definition['targeting']) && is_array($definition['targeting'])) {
                $definition['targeting'] = self::resolveRefs($definition['targeting'], $evaluators, (string) $key);
            }
            $flags[(string) $key] = Flag::fromArray((string) $key, $definition);
        }

        return $flags;
    }

    /**
     * @param iterable<Flag> $flags
     */
    public static function dump(iterable $flags): string
    {
        $document = ['$schema' => self::SCHEMA, 'flags' => []];
        foreach ($flags as $flag) {
            $document['flags'][$flag->key] = $flag->toArray();
        }
        if ([] === $document['flags']) {
            $document['flags'] = new \stdClass();
        }

        return json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)."\n";
    }

    /**
     * @param array<mixed>         $rule
     * @param array<string, mixed> $evaluators
     * @param list<string>         $seen
     *
     * @return array<mixed>
     */
    private static function resolveRefs(array $rule, array $evaluators, string $flagKey, array $seen = []): array
    {
        if (1 === count($rule) && isset($rule['$ref']) && is_string($rule['$ref'])) {
            $name = $rule['$ref'];
            if (!isset($evaluators[$name]) || !is_array($evaluators[$name])) {
                throw new InvalidFlagException(sprintf('Flag "%s" refers to unknown evaluator "%s".', $flagKey, $name));
            }
            if (in_array($name, $seen, true)) {
                throw new InvalidFlagException(sprintf('Evaluator "%s" refers to itself.', $name));
            }

            return self::resolveRefs($evaluators[$name], $evaluators, $flagKey, [...$seen, $name]);
        }
        foreach ($rule as $k => $value) {
            if (is_array($value)) {
                $rule[$k] = self::resolveRefs($value, $evaluators, $flagKey, $seen);
            }
        }

        return $rule;
    }
}
