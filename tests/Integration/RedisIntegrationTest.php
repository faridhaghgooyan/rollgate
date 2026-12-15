<?php

declare(strict_types=1);

namespace Rollgate\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rollgate\Audit\AuditEntry;
use Rollgate\Audit\RedisAuditLog;
use Rollgate\Evaluation\Context;
use Rollgate\Flag;
use Rollgate\FlagManager;
use Rollgate\Redis\RedisClient;
use Rollgate\Redis\RedisClients;
use Rollgate\Rollgate;
use Rollgate\Store\RedisFlagStore;

/**
 * Runs against a real Redis when REDIS_URL is set (CI does this).
 */
final class RedisIntegrationTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function drivers(): iterable
    {
        yield 'phpredis' => ['phpredis'];
        yield 'predis' => ['predis'];
    }

    #[DataProvider('drivers')]
    public function testFullCycle(string $driver): void
    {
        $redis = self::client($driver);
        $prefix = 'rollgate-test:'.bin2hex(random_bytes(4)).':';
        $store = new RedisFlagStore($redis, $prefix);
        $audit = new RedisAuditLog($redis, $prefix, 10);
        $manager = new FlagManager($store, $audit);
        $rollgate = new Rollgate(new RedisFlagStore($redis, $prefix));

        try {
            $manager->save(Flag::boolean('checkout'), 'ci');
            $manager->rollout('checkout', 50, actor: 'ci');

            $on = 0;
            for ($i = 0; $i < 400; ++$i) {
                $on += (int) $rollgate->isEnabled('checkout', Context::for('user-'.$i));
            }
            self::assertEqualsWithDelta(200, $on, 50);

            $manager->disable('checkout', 'ci', 'incident');
            $fresh = new Rollgate(new RedisFlagStore($redis, $prefix));
            self::assertSame('DISABLED', $fresh->boolean('checkout', false, Context::for('user-1'))->reason);

            self::assertSame([AuditEntry::DISABLED, AuditEntry::ROLLOUT, AuditEntry::CREATED], array_map(static fn (AuditEntry $e) => $e->action, $audit->latest()));
            self::assertSame(['checkout'], array_keys($store->all()));

            $manager->delete('checkout');
            $store->reset();
            self::assertSame([], $store->all());
            self::assertNull($store->get('checkout'));
        } finally {
            $redis->del($prefix.'flags');
            $redis->del($prefix.'audit');
        }
    }

    private static function client(string $driver): RedisClient
    {
        $url = getenv('REDIS_URL');
        if (!is_string($url) || '' === $url) {
            self::markTestSkipped('Set REDIS_URL to run Redis integration tests.');
        }
        $parts = parse_url($url);
        $host = $parts['host'] ?? '127.0.0.1';
        $port = $parts['port'] ?? 6379;

        if ('phpredis' === $driver) {
            if (!extension_loaded('redis')) {
                self::markTestSkipped('ext-redis is not installed.');
            }
            $redis = new \Redis();
            $redis->connect($host, $port);

            return RedisClients::wrap($redis);
        }

        return RedisClients::wrap(new \Predis\Client(['host' => $host, 'port' => $port]));
    }
}
