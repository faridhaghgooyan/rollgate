<?php

declare(strict_types=1);

namespace Rollgate\Targeting;

use Rollgate\Exception\TargetingException;

/**
 * flagd's "sem_ver" operation: {"sem_ver": [version, operator, version]}.
 *
 * Operators: =, !=, <, <=, >, >=, ^ (same major) and ~ (same major.minor).
 */
final class SemVer
{
    private const PATTERN = '/^v?(\d+)(?:\.(\d+))?(?:\.(\d+))?(?:-([0-9A-Za-z.\-]+))?(?:\+[0-9A-Za-z.\-]+)?$/';

    /**
     * @param list<mixed> $args
     */
    public static function matches(array $args): bool
    {
        if (3 !== count($args)) {
            throw new TargetingException('"sem_ver" takes three arguments: version, operator, version.');
        }
        [$left, $op, $right] = $args;
        $a = is_string($left) ? self::parse($left) : null;
        $b = is_string($right) ? self::parse($right) : null;
        if (null === $a || null === $b) {
            return false;
        }

        return match ($op) {
            '=' => 0 === self::compare($a, $b),
            '!=' => 0 !== self::compare($a, $b),
            '<' => self::compare($a, $b) < 0,
            '<=' => self::compare($a, $b) <= 0,
            '>' => self::compare($a, $b) > 0,
            '>=' => self::compare($a, $b) >= 0,
            '^' => $a[0] === $b[0],
            '~' => $a[0] === $b[0] && $a[1] === $b[1],
            default => throw new TargetingException(sprintf('Unknown "sem_ver" operator "%s".', is_scalar($op) ? $op : gettype($op))),
        };
    }

    /**
     * @return array{int, int, int, ?string}|null
     */
    private static function parse(string $version): ?array
    {
        if (!preg_match(self::PATTERN, trim($version), $m)) {
            return null;
        }

        return [(int) $m[1], (int) ($m[2] ?? 0), (int) ($m[3] ?? 0), $m[4] ?? null];
    }

    /**
     * @param array{int, int, int, ?string} $a
     * @param array{int, int, int, ?string} $b
     */
    private static function compare(array $a, array $b): int
    {
        for ($i = 0; $i < 3; ++$i) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }
        // A pre-release sorts before the release it precedes.
        return match (true) {
            $a[3] === $b[3] => 0,
            null === $a[3] => 1,
            null === $b[3] => -1,
            default => self::comparePreRelease($a[3], $b[3]),
        };
    }

    private static function comparePreRelease(string $a, string $b): int
    {
        $left = explode('.', $a);
        $right = explode('.', $b);
        for ($i = 0, $n = max(count($left), count($right)); $i < $n; ++$i) {
            if (!isset($left[$i])) {
                return -1;
            }
            if (!isset($right[$i])) {
                return 1;
            }
            $l = $left[$i];
            $r = $right[$i];
            if ($l === $r) {
                continue;
            }
            $lNum = ctype_digit($l);
            $rNum = ctype_digit($r);
            if ($lNum && $rNum) {
                return (int) $l <=> (int) $r;
            }
            if ($lNum !== $rNum) {
                return $lNum ? -1 : 1;
            }

            return strcmp($l, $r) <=> 0;
        }

        return 0;
    }
}
