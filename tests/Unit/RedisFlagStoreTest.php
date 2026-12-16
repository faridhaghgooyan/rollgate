<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Exception\StorageException;
use Rollgate\Flag;
use Rollgate\Store\RedisFlagStore;
use Rollgate\Tests\Fixtures\ArrayRedisClient;

final class RedisFlagStoreTest extends TestCase
{
    private ArrayRedisClient $redis;
    private RedisFlagStore $store;

    protected function setUp(): void
    {
        $this->redis = new ArrayRedisClient();
        $this->store = new RedisFlagStore($this->redis, 'app:');
    }

    public function testStoresFlagsAsFlagdJsonInOneHash(): void
    {
        $this->store->save(Flag::boolean('a', true));

        self::assertSame(['a'], array_keys($this->redis->hashes['app:flags']));
        self::assertSame(['state' => 'ENABLED', 'variants' => ['on' => true, 'off' => false], 'defaultVariant' => 'on'], json_decode($this->redis->hashes['app:flags']['a'], true));
    }

    public function testReadsBack(): void
    {
        $this->store->save(Flag::boolean('a', true));
        $fresh = new RedisFlagStore($this->redis, 'app:');

        self::assertEquals(Flag::boolean('a', true), $fresh->get('a'));
        self::assertNull($fresh->get('b'));
    }

    public function testMemoisesReadsUntilReset(): void
    {
        $this->redis->hSet('app:flags', 'a', json_encode(Flag::boolean('a')->toArray(), JSON_THROW_ON_ERROR));
        $calls = $this->redis->calls;

        $this->store->get('a');
        $this->store->get('a');
        $this->store->get('missing');
        $this->store->get('missing');
        self::assertSame($calls + 2, $this->redis->calls);

        // Another server flips the kill switch.
        $this->redis->hSet('app:flags', 'a', json_encode(Flag::boolean('a')->withEnabled(false)->toArray(), JSON_THROW_ON_ERROR));
        self::assertTrue($this->store->get('a')?->enabled);

        $this->store->reset();
        self::assertFalse($this->store->get('a')?->enabled);
    }

    public function testAllLoadsEverythingInOneCallAndServesGetsFromIt(): void
    {
        $this->store->save(Flag::boolean('b'));
        $this->store->save(Flag::boolean('a'));
        $this->store->reset();
        $calls = $this->redis->calls;

        self::assertSame(['a', 'b'], array_keys($this->store->all()));
        self::assertNotNull($this->store->get('a'));
        self::assertNull($this->store->get('zzz'));
        self::assertSame($calls + 1, $this->redis->calls);
    }

    public function testDelete(): void
    {
        $this->store->save(Flag::boolean('a'));
        $this->store->all();

        self::assertTrue($this->store->delete('a'));
        self::assertFalse($this->store->delete('a'));
        self::assertNull($this->store->get('a'));
        self::assertSame([], $this->store->all());
    }

    public function testAfterAFailedReadSkipsRedisUntilReset(): void
    {
        $redis = new class extends \Rollgate\Tests\Fixtures\ArrayRedisClient {
            public bool $down = true;

            public function hGet(string $key, string $field): ?string
            {
                if ($this->down) {
                    ++$this->calls;

                    throw new StorageException('Connection refused');
                }

                return parent::hGet($key, $field);
            }
        };
        $store = new RedisFlagStore($redis);

        foreach (['a', 'b', 'c'] as $key) {
            try {
                $store->get($key);
                self::fail('Expected a StorageException');
            } catch (StorageException) {
            }
        }
        self::assertSame(1, $redis->calls);

        $redis->down = false;
        $store->reset();
        self::assertNull($store->get('a'));
    }

    public function testCorruptDataIsAStorageError(): void
    {
        $this->redis->hSet('app:flags', 'a', '{"variants": "nope"}');

        $this->expectException(StorageException::class);

        $this->store->get('a');
    }

    public function testInvalidJsonIsAStorageError(): void
    {
        $this->redis->hSet('app:flags', 'a', '{');

        $this->expectException(StorageException::class);

        $this->store->all();
    }
}
