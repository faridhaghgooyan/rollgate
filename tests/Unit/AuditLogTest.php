<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rollgate\Audit\AuditEntry;
use Rollgate\Audit\AuditLog;
use Rollgate\Audit\InMemoryAuditLog;
use Rollgate\Audit\NullAuditLog;
use Rollgate\Audit\RedisAuditLog;
use Rollgate\Tests\Fixtures\ArrayRedisClient;

final class AuditLogTest extends TestCase
{
    /**
     * @return iterable<string, array{AuditLog}>
     */
    public static function logs(): iterable
    {
        yield 'memory' => [new InMemoryAuditLog()];
        yield 'redis' => [new RedisAuditLog(new ArrayRedisClient())];
    }

    #[DataProvider('logs')]
    public function testNewestFirstAndFilteredByFlag(AuditLog $log): void
    {
        $log->record(self::entry('a', AuditEntry::CREATED, 1));
        $log->record(self::entry('b', AuditEntry::CREATED, 2));
        $log->record(self::entry('a', AuditEntry::DISABLED, 3));

        self::assertSame(['disabled', 'created', 'created'], array_map(fn (AuditEntry $e) => $e->action, $log->latest()));
        self::assertSame(['disabled', 'created'], array_map(fn (AuditEntry $e) => $e->action, $log->latest(10, 'a')));
        self::assertCount(1, $log->latest(1));
        self::assertCount(1, $log->latest(1, 'a'));
        self::assertSame([], $log->latest(0));
    }

    public function testRedisRoundTripsEveryField(): void
    {
        $log = new RedisAuditLog(new ArrayRedisClient());
        $entry = new AuditEntry('a', AuditEntry::UPDATED, new \DateTimeImmutable('2026-03-04T05:06:07.123+00:00'), 'ana', ['state' => 'ENABLED'], ['state' => 'DISABLED'], 'incident 42');

        $log->record($entry);

        self::assertEquals($entry, $log->latest()[0]);
    }

    public function testRedisCapsTheList(): void
    {
        $redis = new ArrayRedisClient();
        $log = new RedisAuditLog($redis, 'x:', 3);
        for ($i = 0; $i < 5; ++$i) {
            $log->record(self::entry('f'.$i, AuditEntry::CREATED, $i));
        }

        self::assertCount(3, $redis->lists['x:audit']);
        self::assertSame('f4', $log->latest()[0]->flagKey);
    }

    public function testRedisNeedsRoom(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RedisAuditLog(new ArrayRedisClient(), 'x:', 0);
    }

    public function testNullLogKeepsNothing(): void
    {
        $log = new NullAuditLog();
        $log->record(self::entry('a', AuditEntry::CREATED, 1));

        self::assertSame([], $log->latest());
    }

    private static function entry(string $flag, string $action, int $second): AuditEntry
    {
        return new AuditEntry($flag, $action, new \DateTimeImmutable('@'.$second));
    }
}
