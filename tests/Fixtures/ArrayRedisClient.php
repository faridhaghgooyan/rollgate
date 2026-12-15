<?php

declare(strict_types=1);

namespace Rollgate\Tests\Fixtures;

use Rollgate\Redis\RedisClient;

/**
 * A RedisClient that keeps data in memory and counts round trips.
 */
final class ArrayRedisClient implements RedisClient
{
    /** @var array<string, array<string, string>> */
    public array $hashes = [];
    /** @var array<string, list<string>> */
    public array $lists = [];
    public int $calls = 0;

    public function hGet(string $key, string $field): ?string
    {
        ++$this->calls;

        return $this->hashes[$key][$field] ?? null;
    }

    public function hGetAll(string $key): array
    {
        ++$this->calls;

        return $this->hashes[$key] ?? [];
    }

    public function hSet(string $key, string $field, string $value): void
    {
        ++$this->calls;
        $this->hashes[$key][$field] = $value;
    }

    public function hDel(string $key, string $field): bool
    {
        ++$this->calls;
        $existed = isset($this->hashes[$key][$field]);
        unset($this->hashes[$key][$field]);

        return $existed;
    }

    public function pushCapped(string $key, string $value, int $maxLength): void
    {
        ++$this->calls;
        $list = $this->lists[$key] ?? [];
        array_unshift($list, $value);
        $this->lists[$key] = array_slice($list, 0, $maxLength);
    }

    public function lRange(string $key, int $start, int $stop): array
    {
        ++$this->calls;
        $list = $this->lists[$key] ?? [];

        return array_values(array_slice($list, $start, -1 === $stop ? null : $stop - $start + 1));
    }

    public function del(string $key): void
    {
        ++$this->calls;
        unset($this->hashes[$key], $this->lists[$key]);
    }
}
