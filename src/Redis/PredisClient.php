<?php

declare(strict_types=1);

namespace Rollgate\Redis;

use Predis\ClientInterface;
use Predis\PredisException;
use Rollgate\Exception\StorageException;

/**
 * RedisClient over Predis.
 */
final class PredisClient implements RedisClient
{
    public function __construct(private readonly ClientInterface $redis)
    {
    }

    public function hGet(string $key, string $field): ?string
    {
        $value = $this->call(fn () => $this->redis->hget($key, $field));

        return is_string($value) ? $value : null;
    }

    public function hGetAll(string $key): array
    {
        $values = $this->call(fn () => $this->redis->hgetall($key));

        return is_array($values) ? $values : [];
    }

    public function hSet(string $key, string $field, string $value): void
    {
        $this->call(fn () => $this->redis->hset($key, $field, $value));
    }

    public function hDel(string $key, string $field): bool
    {
        return 1 <= (int) $this->call(fn () => $this->redis->hdel($key, [$field]));
    }

    public function pushCapped(string $key, string $value, int $maxLength): void
    {
        $this->call(function () use ($key, $value, $maxLength) {
            $this->redis->lpush($key, [$value]);
            $this->redis->ltrim($key, 0, $maxLength - 1);
        });
    }

    public function lRange(string $key, int $start, int $stop): array
    {
        $values = $this->call(fn () => $this->redis->lrange($key, $start, $stop));

        return is_array($values) ? array_values($values) : [];
    }

    public function del(string $key): void
    {
        $this->call(fn () => $this->redis->del([$key]));
    }

    private function call(callable $command): mixed
    {
        try {
            return $command();
        } catch (PredisException $e) {
            throw new StorageException('Redis command failed: '.$e->getMessage(), 0, $e);
        }
    }
}
