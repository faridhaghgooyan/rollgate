<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Targeting\Bucketer;

final class BucketerTest extends TestCase
{
    public function testIsStable(): void
    {
        // Pinned values: changing the hash would move users between buckets.
        self::assertSame(70, Bucketer::point('abc', 100));
        self::assertSame(Bucketer::point('flag-user-42', 10_000), Bucketer::point('flag-user-42', 10_000));
    }

    public function testSpreadsEvenly(): void
    {
        $buckets = array_fill(0, 10, 0);
        for ($i = 0; $i < 20_000; ++$i) {
            ++$buckets[Bucketer::point('my-flag'.'user-'.$i, 10)];
        }

        foreach ($buckets as $count) {
            self::assertEqualsWithDelta(2_000, $count, 150);
        }
    }

    public function testPercentageIsInRange(): void
    {
        for ($i = 0; $i < 1_000; ++$i) {
            $p = Bucketer::percentage((string) $i);
            self::assertGreaterThanOrEqual(0, $p);
            self::assertLessThan(100, $p);
        }
    }

    public function testRejectsEmptyRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Bucketer::point('a', 0);
    }
}
