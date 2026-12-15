<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Evaluation\ErrorCode;
use Rollgate\Evaluation\Reason;
use Rollgate\Flag;
use Rollgate\Rollgate;
use Rollgate\Store\InMemoryFlagStore;
use Rollgate\Store\RedisFlagStore;
use Rollgate\Tests\Fixtures\ArrayRedisClient;

final class RollgateTest extends TestCase
{
    private Rollgate $rollgate;

    protected function setUp(): void
    {
        $this->rollgate = new Rollgate(new InMemoryFlagStore([
            Flag::boolean('bool', true),
            new Flag('str', true, ['a' => 'alpha'], 'a'),
            new Flag('int', true, ['a' => 3], 'a'),
            new Flag('float', true, ['a' => 1.5, 'whole' => 2], 'a'),
            new Flag('obj', true, ['a' => ['k' => 'v']], 'a'),
        ]));
    }

    public function testTypedReads(): void
    {
        self::assertTrue($this->rollgate->boolean('bool', false)->value);
        self::assertSame('alpha', $this->rollgate->string('str', '')->value);
        self::assertSame(3, $this->rollgate->integer('int', 0)->value);
        self::assertSame(1.5, $this->rollgate->float('float', 0.0)->value);
        self::assertSame(['k' => 'v'], $this->rollgate->object('obj', [])->value);
        self::assertTrue($this->rollgate->isEnabled('bool'));
        self::assertTrue($this->rollgate->isEnabled('missing', null, true));
    }

    public function testIntegerVariantsReadAsFloats(): void
    {
        $rollgate = new Rollgate(new InMemoryFlagStore([new Flag('f', true, ['whole' => 2], 'whole')]));

        $r = $rollgate->float('f', 0.0);

        self::assertSame(2.0, $r->value);
        self::assertSame('whole', $r->variant);
        self::assertSame(Reason::STATIC, $r->reason);
    }

    public function testTypeMismatch(): void
    {
        $r = $this->rollgate->boolean('str', false);

        self::assertFalse($r->value);
        self::assertSame(ErrorCode::TypeMismatch, $r->errorCode);
    }

    public function testStorageFailureReturnsDefault(): void
    {
        $redis = new ArrayRedisClient();
        $redis->hSet('rollgate:flags', 'a', 'garbage');
        $rollgate = new Rollgate(new RedisFlagStore($redis));

        $r = $rollgate->boolean('a', true);

        self::assertTrue($r->value);
        self::assertSame(ErrorCode::General, $r->errorCode);
    }
}
