<?php

declare(strict_types=1);

namespace Rollgate\Targeting;

use Rollgate\Exception\TargetingException;

/**
 * Evaluates the JsonLogic subset that flagd targeting uses.
 *
 * Supported: var, missing, if (and "?:"), ==, ===, !=, !==, !, !!, and, or,
 * <, <=, >, >=, in, cat, substr, plus flagd's starts_with, ends_with,
 * sem_ver and fractional.
 */
final class JsonLogic
{
    private const MAX_DEPTH = 64;

    /** Set when a "fractional" operation chose the result. */
    private bool $split = false;

    /**
     * @param array<string, mixed> $data
     */
    public function evaluate(mixed $rule, array $data): mixed
    {
        $this->split = false;

        return $this->apply($rule, $data, 0);
    }

    /**
     * Whether the last evaluation went through a percentage split.
     */
    public function wasSplit(): bool
    {
        return $this->split;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function apply(mixed $rule, array $data, int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new TargetingException('The targeting rule is nested too deeply.');
        }
        if (!is_array($rule)) {
            return $rule;
        }
        if (array_is_list($rule)) {
            return array_map(fn ($r) => $this->apply($r, $data, $depth + 1), $rule);
        }
        if (1 !== count($rule)) {
            throw new TargetingException('A JsonLogic operation must have exactly one key, got: '.implode(', ', array_keys($rule)));
        }

        $op = (string) array_key_first($rule);
        $args = $rule[$op];
        if (!is_array($args) || !array_is_list($args)) {
            $args = [$args];
        }
        $d = $depth + 1;

        // Operators that control evaluation of their own arguments.
        switch ($op) {
            case 'if':
            case '?:':
                $count = count($args);
                for ($i = 0; $i + 1 < $count; $i += 2) {
                    if (self::truthy($this->apply($args[$i], $data, $d))) {
                        return $this->apply($args[$i + 1], $data, $d);
                    }
                }

                return 1 === $count % 2 ? $this->apply($args[$count - 1], $data, $d) : null;
            case 'and':
                $value = true;
                foreach ($args as $arg) {
                    $value = $this->apply($arg, $data, $d);
                    if (!self::truthy($value)) {
                        return $value;
                    }
                }

                return $value;
            case 'or':
                $value = false;
                foreach ($args as $arg) {
                    $value = $this->apply($arg, $data, $d);
                    if (self::truthy($value)) {
                        return $value;
                    }
                }

                return $value;
            case 'fractional':
                return $this->fractional($args, $data, $d);
        }

        $values = array_map(fn ($a) => $this->apply($a, $data, $d), $args);

        return match ($op) {
            'var' => self::variable($values, $data),
            'missing' => self::missing($values, $data),
            '==' => self::looseEquals($values[0] ?? null, $values[1] ?? null),
            '!=' => !self::looseEquals($values[0] ?? null, $values[1] ?? null),
            '===' => ($values[0] ?? null) === ($values[1] ?? null),
            '!==' => ($values[0] ?? null) !== ($values[1] ?? null),
            '!' => !self::truthy($values[0] ?? null),
            '!!' => self::truthy($values[0] ?? null),
            '<', '<=', '>', '>=' => self::compare($op, $values),
            'in' => self::in($values[0] ?? null, $values[1] ?? null),
            'cat' => implode('', array_map(self::toString(...), $values)),
            'substr' => self::substr($values),
            'starts_with' => is_string($values[0] ?? null) && is_string($values[1] ?? null) && str_starts_with($values[0], $values[1]),
            'ends_with' => is_string($values[0] ?? null) && is_string($values[1] ?? null) && str_ends_with($values[0], $values[1]),
            'sem_ver' => SemVer::matches($values),
            default => throw new TargetingException(sprintf('Unsupported targeting operation "%s".', $op)),
        };
    }

    /**
     * {"fractional": [<bucket by>?, ["variant", weight], ...]}
     *
     * Without an explicit bucketing value, the flag key plus the targeting
     * key is hashed. Without either, the rule yields null.
     *
     * @param list<mixed>          $args
     * @param array<string, mixed> $data
     */
    private function fractional(array $args, array $data, int $depth): mixed
    {
        if ([] === $args) {
            throw new TargetingException('"fractional" needs at least one variant.');
        }
        $bucketBy = null;
        if (!is_array($args[0]) || !array_is_list($args[0])) {
            $bucketBy = $this->apply(array_shift($args), $data, $depth);
            if (null === $bucketBy || is_array($bucketBy)) {
                return null;
            }
            $bucketBy = self::toString($bucketBy);
        } else {
            $targetingKey = $data['targetingKey'] ?? null;
            if (!is_string($targetingKey) || '' === $targetingKey) {
                return null;
            }
            $flagKey = $data['$flagd']['flagKey'] ?? '';
            $bucketBy = (is_string($flagKey) ? $flagKey : '').$targetingKey;
        }

        $distribution = [];
        $total = 0;
        foreach ($args as $entry) {
            if (!is_array($entry) || !array_is_list($entry) || [] === $entry) {
                throw new TargetingException('Each "fractional" entry must be ["variant", weight].');
            }
            $variant = $this->apply($entry[0], $data, $depth);
            $weight = $entry[1] ?? 1;
            if (!is_int($weight) && !(is_float($weight) && floor($weight) === $weight)) {
                throw new TargetingException('"fractional" weights must be whole numbers.');
            }
            $weight = (int) $weight;
            if ($weight < 0) {
                throw new TargetingException('"fractional" weights cannot be negative.');
            }
            $distribution[] = [$variant, $weight];
            $total += $weight;
        }
        if (0 === $total) {
            return null;
        }
        if ($total > 2147483647) {
            throw new TargetingException('"fractional" weights add up to more than 2^31-1.');
        }

        $point = Bucketer::point($bucketBy, $total);
        $cumulative = 0;
        foreach ($distribution as [$variant, $weight]) {
            $cumulative += $weight;
            if ($point < $cumulative) {
                $this->split = true;

                return $variant;
            }
        }

        return null; // unreachable
    }

    /**
     * @param list<mixed>          $values
     * @param array<string, mixed> $data
     */
    private static function variable(array $values, array $data): mixed
    {
        $path = $values[0] ?? null;
        $default = $values[1] ?? null;
        if (null === $path || '' === $path) {
            return $data;
        }
        $current = $data;
        foreach (explode('.', self::toString($path)) as $segment) {
            if (is_array($current) && array_key_exists($segment, $current)) {
                $current = $current[$segment];
            } else {
                return $default;
            }
        }

        return $current;
    }

    /**
     * @param list<mixed>          $values
     * @param array<string, mixed> $data
     *
     * @return list<mixed>
     */
    private static function missing(array $values, array $data): array
    {
        if (isset($values[0]) && is_array($values[0])) {
            $values = $values[0];
        }
        $missing = [];
        foreach ($values as $path) {
            $value = self::variable([$path], $data);
            if (null === $value || '' === $value) {
                $missing[] = $path;
            }
        }

        return $missing;
    }

    /**
     * @param list<mixed> $values
     */
    private static function compare(string $op, array $values): bool
    {
        $check = static function (mixed $a, mixed $b) use ($op): bool {
            if (null === $a || null === $b || is_array($a) || is_array($b) || is_bool($a) || is_bool($b)) {
                return false;
            }
            if (is_numeric($a) && is_numeric($b)) {
                $a += 0;
                $b += 0;
            } elseif (!is_string($a) || !is_string($b)) {
                return false;
            }

            return match ($op) {
                '<' => $a < $b,
                '<=' => $a <= $b,
                '>' => $a > $b,
                default => $a >= $b,
            };
        };

        // {"<": [1, x, 10]} means 1 < x < 10.
        if (3 === count($values) && in_array($op, ['<', '<='], true)) {
            return $check($values[0], $values[1]) && $check($values[1], $values[2]);
        }

        return $check($values[0] ?? null, $values[1] ?? null);
    }

    private static function in(mixed $needle, mixed $haystack): bool
    {
        if (is_array($haystack)) {
            foreach ($haystack as $item) {
                if (self::looseEquals($needle, $item)) {
                    return true;
                }
            }

            return false;
        }
        if (is_string($haystack) && (is_string($needle) || is_int($needle) || is_float($needle))) {
            return '' !== (string) $needle && str_contains($haystack, (string) $needle);
        }

        return false;
    }

    /**
     * @param list<mixed> $values
     */
    private static function substr(array $values): string
    {
        $string = self::toString($values[0] ?? '');
        $start = (int) ($values[1] ?? 0);
        $length = isset($values[2]) ? (int) $values[2] : null;

        return mb_substr($string, $start, $length);
    }

    private static function looseEquals(mixed $a, mixed $b): bool
    {
        if (is_numeric($a) && is_numeric($b)) {
            return $a + 0 == $b + 0;
        }
        if (is_bool($a) || is_bool($b)) {
            return self::truthy($a) === self::truthy($b);
        }

        return $a === $b;
    }

    public static function truthy(mixed $value): bool
    {
        return match (true) {
            is_array($value) => [] !== $value,
            is_string($value) => '' !== $value,
            default => (bool) $value,
        };
    }

    private static function toString(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? 'true' : 'false',
            null === $value => '',
            is_scalar($value) => (string) $value,
            default => json_encode($value, JSON_THROW_ON_ERROR),
        };
    }
}
