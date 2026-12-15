<?php

declare(strict_types=1);

namespace Rollgate\OpenFeature;

use OpenFeature\implementation\provider\AbstractProvider;
use OpenFeature\implementation\provider\ResolutionDetailsBuilder;
use OpenFeature\implementation\provider\ResolutionError;
use OpenFeature\interfaces\flags\EvaluationContext;
use OpenFeature\interfaces\provider\ErrorCode as OpenFeatureErrorCode;
use OpenFeature\interfaces\provider\ResolutionDetails;
use Rollgate\Evaluation\Context;
use Rollgate\Evaluation\Resolution;
use Rollgate\Rollgate;

/**
 * OpenFeature provider backed by Rollgate.
 *
 *     OpenFeatureAPI::getInstance()->setProvider(new RollgateProvider($rollgate));
 */
class RollgateProvider extends AbstractProvider
{
    protected static string $NAME = 'Rollgate';

    public function __construct(private readonly Rollgate $rollgate)
    {
    }

    public function resolveBooleanValue(string $flagKey, bool $defaultValue, ?EvaluationContext $context = null): ResolutionDetails
    {
        return $this->details($this->rollgate->boolean($flagKey, $defaultValue, self::context($context)));
    }

    public function resolveStringValue(string $flagKey, string $defaultValue, ?EvaluationContext $context = null): ResolutionDetails
    {
        return $this->details($this->rollgate->string($flagKey, $defaultValue, self::context($context)));
    }

    public function resolveIntegerValue(string $flagKey, int $defaultValue, ?EvaluationContext $context = null): ResolutionDetails
    {
        return $this->details($this->rollgate->integer($flagKey, $defaultValue, self::context($context)));
    }

    public function resolveFloatValue(string $flagKey, float $defaultValue, ?EvaluationContext $context = null): ResolutionDetails
    {
        return $this->details($this->rollgate->float($flagKey, $defaultValue, self::context($context)));
    }

    /**
     * @param array<mixed> $defaultValue
     */
    public function resolveObjectValue(string $flagKey, array $defaultValue, ?EvaluationContext $context = null): ResolutionDetails
    {
        return $this->details($this->rollgate->object($flagKey, $defaultValue, self::context($context)));
    }

    public static function context(?EvaluationContext $context): Context
    {
        if (null === $context) {
            return new Context();
        }
        $attributes = [];
        foreach ($context->getAttributes()->toArray() as $name => $value) {
            $attributes[$name] = $value instanceof \DateTimeInterface ? $value->getTimestamp() : $value;
        }

        return new Context($context->getTargetingKey(), $attributes);
    }

    private function details(Resolution $resolution): ResolutionDetails
    {
        $builder = (new ResolutionDetailsBuilder())
            ->withValue($resolution->value)
            ->withReason($resolution->reason);
        if (null !== $resolution->variant) {
            $builder->withVariant($resolution->variant);
        }
        if (null !== $resolution->errorCode) {
            $builder->withError(new ResolutionError(OpenFeatureErrorCode::from($resolution->errorCode->value), $resolution->errorMessage));
        }

        return $builder->build();
    }
}
