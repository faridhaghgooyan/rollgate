<?php

declare(strict_types=1);

namespace Rollgate\Redis;

use Rollgate\Exception\StorageException;

/**
 * RedisClient over the phpredis extension (\Redis or \RedisCluster).
 */
final class PhpRedisClient implements RedisClient
{
    public function __construct(private readonly \Redis|\RedisCluster $redis)
    {
    }

    public function hGet(string $key, string $field): ?string
    {
        $value = $this->call(fn () => $this->redis->hGet($key, $field));

        return is_string($value) ? $value : null;
    }

    public function hGetAll(string $key): array
    {
        $values = $this->call(fn () => $this->redis->hGetAll($key));

        return is_array($values) ? $values : [];
    }

    public function hSet(string $key, string $field, string $value): void
    {
        $this->call(fn () => $this->redis->hSet($key, $field, $value));
    }

    public function hDel(string $key, string $field): bool
    {
        return 1 <= (int) $this->call(fn () => $this->redis->hDel($key, $field));
    }

    public function pushCapped(string $key, string $value, int $maxLength): void
    {
        $this->call(function () use ($key, $value, $maxLength) {
            $this->redis->lPush($key, $value);
            $this->redis->lTrim($key, 0, $maxLength - 1);
        });
    }

    public function lRange(string $key, int $start, int $stop): array
    {
        $values = $this->call(fn () => $this->redis->lRange($key, $start, $stop));

        return is_array($values) ? array_values($values) : [];
    }

    public function del(string $key): void
    {
        $this->call(fn () => $this->redis->del($key));
    }

    private function call(callable $command): mixed
    {
        try {
            return $command();
        } catch (\RedisException|\RedisClusterException $e) {
            throw new StorageException('Redis command failed: '.$e->getMessage(), 0, $e);
        }
    }
}
