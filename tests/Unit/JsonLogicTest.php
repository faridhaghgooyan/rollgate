<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rollgate\Exception\TargetingException;
use Rollgate\Targeting\JsonLogic;

final class JsonLogicTest extends TestCase
{
    private const DATA = [
        'targetingKey' => 'user-1',
        'email' => 'ana@example.com',
        'plan' => 'pro',
        'age' => 34,
        'country' => 'NL',
        'beta' => true,
        'app' => ['version' => '2.3.1'],
        '$flagd' => ['flagKey' => 'f', 'timestamp' => 1767268800],
    ];

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function rules(): iterable
    {
        yield 'literal' => ['on', 'on'];
        yield 'var' => [['var' => 'plan'], 'pro'];
        yield 'var dotted' => [['var' => 'app.version'], '2.3.1'];
        yield 'var default' => [['var' => ['nope', 'fallback']], 'fallback'];
        yield 'var missing' => [['var' => 'nope'], null];
        yield 'missing' => [['missing' => ['plan', 'team']], ['team']];
        yield '==' => [['==' => [['var' => 'plan'], 'pro']], true];
        yield '== numeric string' => [['==' => [['var' => 'age'], '34']], true];
        yield '!=' => [['!=' => [['var' => 'plan'], 'free']], true];
        yield '===' => [['===' => [['var' => 'age'], '34']], false];
        yield '!==' => [['!==' => [['var' => 'age'], '34']], true];
        yield '!' => [['!' => [['var' => 'beta']]], false];
        yield '!!' => [['!!' => [['var' => 'nope']]], false];
        yield 'and' => [['and' => [true, ['var' => 'plan']]], 'pro'];
        yield 'and short-circuits' => [['and' => [false, ['nope' => 1]]], false];
        yield 'or' => [['or' => [false, ['var' => 'country']]], 'NL'];
        yield 'or short-circuits' => [['or' => [true, ['nope' => 1]]], true];
        yield '<' => [['<' => [['var' => 'age'], 40]], true];
        yield '<=' => [['<=' => [['var' => 'age'], 34]], true];
        yield '>' => [['>' => [['var' => 'age'], 40]], false];
        yield '>=' => [['>=' => [['var' => 'age'], 18]], true];
        yield 'between' => [['<' => [18, ['var' => 'age'], 65]], true];
        yield 'compare with null' => [['>' => [['var' => 'nope'], 1]], false];
        yield 'in array' => [['in' => [['var' => 'country'], ['NL', 'BE']]], true];
        yield 'not in array' => [['in' => [['var' => 'country'], ['DE']]], false];
        yield 'in string' => [['in' => ['example', ['var' => 'email']]], true];
        yield 'cat' => [['cat' => ['a', 1, true]], 'a1true'];
        yield 'substr' => [['substr' => ['abcdef', 2, 2]], 'cd'];
        yield 'starts_with' => [['starts_with' => [['var' => 'email'], 'ana']], true];
        yield 'ends_with' => [['ends_with' => [['var' => 'email'], '@example.com']], true];
        yield 'ends_with non-string' => [['ends_with' => [['var' => 'age'], '4']], false];
        yield 'sem_ver' => [['sem_ver' => [['var' => 'app.version'], '>=', '2.0.0']], true];
        yield 'if then' => [['if' => [['==' => [['var' => 'plan'], 'pro']], 'on', 'off']], 'on'];
        yield 'if else' => [['if' => [['==' => [['var' => 'plan'], 'free']], 'on', 'off']], 'off'];
        yield 'if elseif' => [['if' => [false, 'a', true, 'b', 'c']], 'b'];
        yield 'if without else' => [['if' => [false, 'a']], null];
        yield 'flag key' => [['var' => '$flagd.flagKey'], 'f'];
        yield 'timestamp' => [['>' => [['var' => '$flagd.timestamp'], 0]], true];
    }

    #[DataProvider('rules')]
    public function testEvaluates(mixed $rule, mixed $expected): void
    {
        self::assertSame($expected, (new JsonLogic())->evaluate($rule, self::DATA));
    }

    public function testFractionalIsStableAndMarksASplit(): void
    {
        $logic = new JsonLogic();
        $rule = ['fractional' => [['on', 50], ['off', 50]]];

        $first = $logic->evaluate($rule, self::DATA);
        self::assertTrue($logic->wasSplit());
        self::assertContains($first, ['on', 'off']);
        for ($i = 0; $i < 10; ++$i) {
            self::assertSame($first, $logic->evaluate($rule, self::DATA));
        }

        $logic->evaluate('on', self::DATA);
        self::assertFalse($logic->wasSplit());
    }

    public function testFractionalSplitsRoughlyByWeight(): void
    {
        $logic = new JsonLogic();
        $rule = ['fractional' => [['on', 25], ['off', 75]]];
        $on = 0;
        for ($i = 0; $i < 10_000; ++$i) {
            if ('on' === $logic->evaluate($rule, ['targetingKey' => 'user-'.$i, '$flagd' => ['flagKey' => 'f']])) {
                ++$on;
            }
        }

        self::assertEqualsWithDelta(2_500, $on, 200);
    }

    public function testFractionalRolloutsOnlyGrow(): void
    {
        $logic = new JsonLogic();
        for ($i = 0; $i < 2_000; ++$i) {
            $data = ['targetingKey' => 'user-'.$i, '$flagd' => ['flagKey' => 'f']];
            $at10 = $logic->evaluate(['fractional' => [['on', 1000], ['off', 9000]]], $data);
            $at30 = $logic->evaluate(['fractional' => [['on', 3000], ['off', 7000]]], $data);
            if ('on' === $at10) {
                self::assertSame('on', $at30, 'user-'.$i.' dropped out when the rollout grew');
            }
        }
    }

    public function testFractionalWithExplicitBucketingValue(): void
    {
        $logic = new JsonLogic();
        $rule = ['fractional' => [['var' => 'email'], ['a', 1], ['b', 1]]];

        $result = $logic->evaluate($rule, ['email' => 'x@y.z']);

        self::assertContains($result, ['a', 'b']);
        self::assertSame($result, $logic->evaluate($rule, ['email' => 'x@y.z', 'targetingKey' => 'other']));
    }

    public function testFractionalWithoutTargetingKeyYieldsNull(): void
    {
        $logic = new JsonLogic();

        self::assertNull($logic->evaluate(['fractional' => [['on', 1], ['off', 1]]], ['$flagd' => ['flagKey' => 'f']]));
        self::assertFalse($logic->wasSplit());
    }

    public function testFractionalDefaultsWeightToOne(): void
    {
        self::assertSame('only', (new JsonLogic())->evaluate(['fractional' => [['only']]], self::DATA));
    }

    public function testFractionalAllZeroWeightsYieldsNull(): void
    {
        self::assertNull((new JsonLogic())->evaluate(['fractional' => [['on', 0], ['off', 0]]], self::DATA));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidRules(): iterable
    {
        yield 'unknown op' => [['regex' => ['a', 'b']]];
        yield 'two keys' => [['==' => [1, 1], '!=' => [1, 2]]];
        yield 'bad fractional entry' => [['fractional' => [['on', 1], 'off']]];
        yield 'negative weight' => [['fractional' => [['on', -1]]]];
        yield 'fractional weight not whole' => [['fractional' => [['on', 1.5]]]];
        yield 'empty fractional' => [['fractional' => []]];
        yield 'sem_ver arity' => [['sem_ver' => ['1.0.0', '>']]];
        yield 'sem_ver operator' => [['sem_ver' => ['1.0.0', '<>', '1.0.0']]];
    }

    #[DataProvider('invalidRules')]
    public function testRejectsInvalidRules(mixed $rule): void
    {
        $this->expectException(TargetingException::class);

        (new JsonLogic())->evaluate($rule, self::DATA);
    }

    public function testRejectsDeepNesting(): void
    {
        $rule = true;
        for ($i = 0; $i < 100; ++$i) {
            $rule = ['!' => [$rule]];
        }

        $this->expectException(TargetingException::class);

        (new JsonLogic())->evaluate($rule, []);
    }
}
