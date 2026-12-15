<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Redis\PredisClient;
use Rollgate\Redis\RedisClients;
use Rollgate\Tests\Fixtures\ArrayRedisClient;

final class RedisClientsTest extends TestCase
{
    public function testWrapsKnownClients(): void
    {
        $client = new ArrayRedisClient();

        self::assertSame($client, RedisClients::wrap($client));
        self::assertInstanceOf(PredisClient::class, RedisClients::wrap(new \Predis\Client()));
    }

    public function testRejectsOtherObjects(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        RedisClients::wrap(new \stdClass());
    }
}
