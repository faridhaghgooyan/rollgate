<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use OpenFeature\implementation\flags\Attributes;
use OpenFeature\implementation\flags\EvaluationContext;
use OpenFeature\OpenFeatureAPI;
use PHPUnit\Framework\TestCase;
use Rollgate\Flag;
use Rollgate\OpenFeature\RollgateProvider;
use Rollgate\Rollgate;
use Rollgate\Store\InMemoryFlagStore;

final class RollgateProviderTest extends TestCase
{
    private RollgateProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new RollgateProvider(new Rollgate(new InMemoryFlagStore([
            Flag::boolean('checkout')->withTargeting(['if' => [['==' => [['var' => 'plan'], 'pro']], 'on']]),
            new Flag('theme', true, ['dark' => 'dark', 'light' => 'light'], 'light'),
            new Flag('limit', true, ['low' => 10], 'low'),
            new Flag('ratio', true, ['half' => 0.5], 'half'),
            new Flag('config', true, ['v1' => ['retries' => 3]], 'v1'),
            Flag::boolean('killed', true)->withEnabled(false),
        ])));
    }

    public function testMetadata(): void
    {
        self::assertSame('Rollgate', $this->provider->getMetadata()->getName());
    }

    public function testResolvesThroughTheOpenFeatureClient(): void
    {
        $api = OpenFeatureAPI::getInstance();
        $api->setProvider($this->provider);
        $client = $api->getClient('test');

        $pro = new EvaluationContext('user-1', new Attributes(['plan' => 'pro']));
        $free = new EvaluationContext('user-2', new Attributes(['plan' => 'free']));

        self::assertTrue($client->getBooleanValue('checkout', false, $pro));
        self::assertFalse($client->getBooleanValue('checkout', true, $free));
        self::assertSame('light', $client->getStringValue('theme', 'x'));
        self::assertSame(10, $client->getIntegerValue('limit', 0));
        self::assertSame(0.5, $client->getFloatValue('ratio', 0.0));
        self::assertSame(['retries' => 3], $client->getObjectValue('config', []));

        $details = $client->getBooleanDetails('checkout', false, $pro);
        self::assertSame('TARGETING_MATCH', $details->getReason());
        self::assertSame('on', $details->getVariant());
    }

    public function testDisabledFlag(): void
    {
        $details = $this->provider->resolveBooleanValue('killed', false);

        self::assertFalse($details->getValue());
        self::assertSame('DISABLED', $details->getReason());
        self::assertNull($details->getError());
    }

    public function testErrorsCarryOpenFeatureCodes(): void
    {
        $missing = $this->provider->resolveStringValue('nope', 'fallback');
        $mismatch = $this->provider->resolveIntegerValue('theme', 7);

        self::assertSame('fallback', $missing->getValue());
        self::assertSame('ERROR', $missing->getReason());
        self::assertSame('FLAG_NOT_FOUND', (string) $missing->getError()?->getResolutionErrorCode());
        self::assertSame(7, $mismatch->getValue());
        self::assertSame('TYPE_MISMATCH', (string) $mismatch->getError()?->getResolutionErrorCode());
    }

    public function testDatesBecomeTimestamps(): void
    {
        $context = RollgateProvider::context(new EvaluationContext('u', new Attributes(['signedUp' => new \DateTime('@1700000000')])));

        self::assertSame('u', $context->targetingKey);
        self::assertSame(['signedUp' => 1700000000], $context->attributes);
    }
}
