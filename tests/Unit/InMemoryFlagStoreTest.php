<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Flag;
use Rollgate\Store\InMemoryFlagStore;

final class InMemoryFlagStoreTest extends TestCase
{
    public function testCrud(): void
    {
        $store = new InMemoryFlagStore([Flag::boolean('b'), Flag::boolean('a')]);

        self::assertSame(['a', 'b'], array_keys($store->all()));
        self::assertNotNull($store->get('a'));
        self::assertTrue($store->delete('a'));
        self::assertFalse($store->delete('a'));
        self::assertNull($store->get('a'));
    }
}
