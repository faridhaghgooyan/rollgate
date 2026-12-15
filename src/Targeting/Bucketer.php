<?php

declare(strict_types=1);

namespace Rollgate\Targeting;

/**
 * Maps a string to a stable point in a range, so the same user always lands
 * in the same rollout bucket, on every server and every request.
 *
 * Uses 32-bit MurmurHash3 (seed 0), as flagd does for fractional rollouts.
 */
final class Bucketer
{
    private const RANGE = 4294967296; // 2^32

    /**
     * @return int a point in [0, $size)
     */
    public static function point(string $input, int $size): int
    {
        if ($size < 1) {
            throw new \InvalidArgumentException('The bucket range must be at least 1.');
        }
        $hash = (int) hexdec(hash('murmur3a', $input));

        // $hash < 2^32 and $size < 2^31, so the product fits in 64 bits.
        return intdiv($hash * $size, self::RANGE);
    }

    /**
     * @return float a percentage in [0, 100)
     */
    public static function percentage(string $input): float
    {
        return self::point($input, 1_000_000) / 10_000;
    }
}
