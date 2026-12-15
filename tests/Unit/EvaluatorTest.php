<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Evaluation\Context;
use Rollgate\Evaluation\ErrorCode;
use Rollgate\Evaluation\Evaluator;
use Rollgate\Evaluation\Reason;
use Rollgate\Flag;
use Rollgate\Tests\Fixtures\FrozenClock;

final class EvaluatorTest extends TestCase
{
    private Evaluator $evaluator;

    protected function setUp(): void
    {
        $this->evaluator = new Evaluator(new FrozenClock());
    }

    public function testMissingFlag(): void
    {
        $r = $this->evaluator->evaluate(null, 'nope', 'default');

        self::assertSame('default', $r->value);
        self::assertSame(Reason::ERROR, $r->reason);
        self::assertSame(ErrorCode::FlagNotFound, $r->errorCode);
        self::assertTrue($r->isError());
    }

    public function testDisabledFlagReturnsCallerDefault(): void
    {
        $flag = Flag::boolean('a', true)->withEnabled(false);

        $r = $this->evaluator->evaluate($flag, 'a', false);

        self::assertFalse($r->value);
        self::assertSame(Reason::DISABLED, $r->reason);
        self::assertNull($r->variant);
        self::assertFalse($r->isError());
    }

    public function testStaticFlag(): void
    {
        $r = $this->evaluator->evaluate(Flag::boolean('a', true), 'a', false);

        self::assertTrue($r->value);
        self::assertSame('on', $r->variant);
        self::assertSame(Reason::STATIC, $r->reason);
    }

    public function testNoDefaultVariantFallsBackToCallerDefault(): void
    {
        $flag = new Flag('a', true, ['on' => true], null);

        $r = $this->evaluator->evaluate($flag, 'a', false);

        self::assertFalse($r->value);
        self::assertSame(Reason::DEFAULT, $r->reason);
    }

    public function testTargetingMatch(): void
    {
        $flag = Flag::boolean('a')->withTargeting(['if' => [['in' => [['var' => 'country'], ['NL', 'BE']]], 'on']]);

        $match = $this->evaluator->evaluate($flag, 'a', false, Context::for('u1', ['country' => 'NL']));
        $noMatch = $this->evaluator->evaluate($flag, 'a', false, Context::for('u1', ['country' => 'DE']));

        self::assertTrue($match->value);
        self::assertSame(Reason::TARGETING_MATCH, $match->reason);
        self::assertFalse($noMatch->value);
        self::assertSame('off', $noMatch->variant);
        self::assertSame(Reason::DEFAULT, $noMatch->reason);
    }

    public function testBooleanTargetingResultNamesVariant(): void
    {
        $flag = new Flag('a', true, ['true' => 'yes', 'false' => 'no'], 'false', ['==' => [['var' => 'plan'], 'pro']]);

        self::assertSame('yes', $this->evaluator->evaluate($flag, 'a', '', Context::for(null, ['plan' => 'pro']))->value);
        self::assertSame('no', $this->evaluator->evaluate($flag, 'a', '', Context::for(null, ['plan' => 'free']))->value);
    }

    public function testSplit(): void
    {
        $flag = Flag::boolean('a')->withTargeting(['fractional' => [['on', 100], ['off', 0]]]);

        $r = $this->evaluator->evaluate($flag, 'a', false, Context::for('user-7'));

        self::assertTrue($r->value);
        self::assertSame(Reason::SPLIT, $r->reason);
    }

    public function testSplitWithoutTargetingKeyUsesDefaultVariant(): void
    {
        $flag = Flag::boolean('a')->withTargeting(['fractional' => [['on', 100], ['off', 0]]]);

        $r = $this->evaluator->evaluate($flag, 'a', true);

        self::assertFalse($r->value);
        self::assertSame(Reason::DEFAULT, $r->reason);
    }

    public function testTargetingCanUseTimestamp(): void
    {
        $launch = (new \DateTimeImmutable('2026-01-01T00:00:00+00:00'))->getTimestamp();
        $flag = Flag::boolean('a')->withTargeting(['if' => [['>=' => [['var' => '$flagd.timestamp'], $launch]], 'on']]);

        self::assertTrue($this->evaluator->evaluate($flag, 'a', false)->value);
    }

    public function testUnknownVariantIsAnError(): void
    {
        $flag = Flag::boolean('a')->withTargeting(['var' => 'plan']);

        $r = $this->evaluator->evaluate($flag, 'a', false, Context::for(null, ['plan' => 'gold']));

        self::assertFalse($r->value);
        self::assertSame(ErrorCode::General, $r->errorCode);
        self::assertStringContainsString('"gold"', (string) $r->errorMessage);
    }

    public function testBrokenTargetingIsAParseError(): void
    {
        $flag = Flag::boolean('a')->withTargeting(['regex' => ['x', 'y']]);

        $r = $this->evaluator->evaluate($flag, 'a', true);

        self::assertTrue($r->value);
        self::assertSame(ErrorCode::ParseError, $r->errorCode);
    }

    public function testObjectVariant(): void
    {
        $flag = new Flag('limits', true, ['basic' => ['rpm' => 60], 'pro' => ['rpm' => 600]], 'basic', ['if' => [['==' => [['var' => 'plan'], 'pro']], 'pro']]);

        self::assertSame(['rpm' => 600], $this->evaluator->evaluate($flag, 'limits', [], Context::for('a', ['plan' => 'pro']))->value);
    }
}
