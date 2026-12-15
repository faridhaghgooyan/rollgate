<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rollgate\Exception\InvalidFlagException;
use Rollgate\Flag;

final class FlagTest extends TestCase
{
    public function testRoundTripsAFlagdDefinition(): void
    {
        $definition = [
            'state' => 'ENABLED',
            'variants' => ['red' => '#f00', 'blue' => '#00f'],
            'defaultVariant' => 'red',
            'targeting' => ['if' => [['==', [['var' => 'plan'], 'pro']], 'blue']],
            'metadata' => ['description' => 'Button colour'],
        ];

        $flag = Flag::fromArray('button-colour', $definition);

        self::assertTrue($flag->enabled);
        self::assertSame('red', $flag->defaultVariant);
        self::assertSame($definition, $flag->toArray());
    }

    public function testDisabledState(): void
    {
        $flag = Flag::fromArray('x', ['state' => 'DISABLED', 'variants' => ['on' => true], 'defaultVariant' => 'on']);

        self::assertFalse($flag->enabled);
        self::assertSame('DISABLED', $flag->toArray()['state']);
    }

    public function testBooleanShortcut(): void
    {
        $flag = Flag::boolean('new-checkout', true);

        self::assertSame(['on' => true, 'off' => false], $flag->variants);
        self::assertSame('on', $flag->defaultVariant);
    }

    public function testWithersReturnNewFlags(): void
    {
        $flag = Flag::boolean('a');
        $off = $flag->withEnabled(false);

        self::assertTrue($flag->enabled);
        self::assertFalse($off->enabled);
        self::assertSame(['fractional' => [['on', 1]]], $flag->withTargeting(['fractional' => [['on', 1]]])->targeting);
        self::assertSame('on', $flag->withDefaultVariant('on')->defaultVariant);
        self::assertSame(['owner' => 'growth'], $flag->withMetadata(['owner' => 'growth'])->metadata);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function invalidDefinitions(): iterable
    {
        yield 'bad key' => ['has space', ['variants' => ['on' => true]]];
        yield 'no variants' => ['a', []];
        yield 'empty variants' => ['a', ['variants' => []]];
        yield 'unnamed variant' => ['a', ['variants' => [true]]];
        yield 'null variant value' => ['a', ['variants' => ['on' => null]]];
        yield 'unknown default' => ['a', ['variants' => ['on' => true], 'defaultVariant' => 'off']];
        yield 'bad state' => ['a', ['state' => 'ON', 'variants' => ['on' => true]]];
        yield 'bad targeting' => ['a', ['variants' => ['on' => true], 'targeting' => 'on']];
        yield 'bad metadata' => ['a', ['variants' => ['on' => true], 'metadata' => 'x']];
        yield 'non-string default' => ['a', ['variants' => ['on' => true], 'defaultVariant' => 1]];
    }

    /**
     * @param array<string, mixed> $definition
     */
    #[DataProvider('invalidDefinitions')]
    public function testRejectsInvalidDefinitions(string $key, array $definition): void
    {
        $this->expectException(InvalidFlagException::class);

        Flag::fromArray($key, $definition);
    }

    public function testEmptyTargetingMeansNone(): void
    {
        self::assertNull(Flag::fromArray('a', ['variants' => ['on' => true], 'targeting' => []])->targeting);
    }
}
