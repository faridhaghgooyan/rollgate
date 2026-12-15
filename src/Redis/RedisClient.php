<?php

declare(strict_types=1);

namespace Rollgate\Redis;

/**
 * The handful of Redis commands Rollgate uses.
 *
 * Adapters exist for phpredis and Predis; wrap a connection you already have
 * with RedisClients::wrap().
 */
interface RedisClient
{
    public function hGet(string $key, string $field): ?string;

    /**
     * @return array<string, string>
     */
    public function hGetAll(string $key): array;

    public function hSet(string $key, string $field, string $value): void;

    public function hDel(string $key, string $field): bool;

    /**
     * Prepends to a list and trims it to $maxLength entries.
     */
    public function pushCapped(string $key, string $value, int $maxLength): void;

    /**
     * @return list<string>
     */
    public function lRange(string $key, int $start, int $stop): array;

    public function del(string $key): void;
}
