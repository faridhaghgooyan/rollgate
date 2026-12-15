<?php

declare(strict_types=1);

namespace Rollgate\Redis;

/**
 * Wraps whatever Redis connection the application already has.
 */
final class RedisClients
{
    public static function wrap(object $connection): RedisClient
    {
        return match (true) {
            $connection instanceof RedisClient => $connection,
            $connection instanceof \Redis, $connection instanceof \RedisCluster => new PhpRedisClient($connection),
            $connection instanceof \Predis\ClientInterface => new PredisClient($connection),
            default => throw new \InvalidArgumentException(sprintf('Rollgate cannot use a %s as a Redis connection; pass a \Redis, \RedisCluster, Predis client or %s.', get_debug_type($connection), RedisClient::class)),
        };
    }

    private function __construct()
    {
    }
}
