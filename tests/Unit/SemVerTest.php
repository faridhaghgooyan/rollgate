<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rollgate\Targeting\SemVer;

final class SemVerTest extends TestCase
{
    /**
     * @return iterable<array{string, string, string, bool}>
     */
    public static function cases(): iterable
    {
        yield ['1.2.3', '=', '1.2.3', true];
        yield ['v1.2.3', '=', '1.2.3', true];
        yield ['1.2', '=', '1.2.0', true];
        yield ['1.2.3', '!=', '1.2.4', true];
        yield ['1.2.3', '<', '1.10.0', true];
        yield ['1.2.3', '<=', '1.2.3', true];
        yield ['2.0.0', '>', '1.99.99', true];
        yield ['2.0.0', '>=', '2.0.1', false];
        yield ['1.0.0-alpha', '<', '1.0.0', true];
        yield ['1.0.0-alpha', '<', '1.0.0-alpha.1', true];
        yield ['1.0.0-alpha.1', '<', '1.0.0-alpha.beta', true];
        yield ['1.0.0-beta.2', '<', '1.0.0-beta.11', true];
        yield ['1.0.0-rc.1', '>', '1.0.0-beta.11', true];
        yield ['1.0.0+build.1', '=', '1.0.0+build.2', true];
        yield ['1.9.0', '^', '1.0.0', true];
        yield ['2.0.0', '^', '1.0.0', false];
        yield ['1.2.9', '~', '1.2.0', true];
        yield ['1.3.0', '~', '1.2.0', false];
        yield ['not-a-version', '=', '1.0.0', false];
    }

    #[DataProvider('cases')]
    public function testCompares(string $left, string $op, string $right, bool $expected): void
    {
        self::assertSame($expected, SemVer::matches([$left, $op, $right]));
    }

    public function testNonStringVersionDoesNotMatch(): void
    {
        self::assertFalse(SemVer::matches([null, '=', '1.0.0']));
    }
}
