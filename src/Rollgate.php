<?php

declare(strict_types=1);

namespace Rollgate;

use Psr\Clock\ClockInterface;
use Rollgate\Evaluation\Context;
use Rollgate\Evaluation\ErrorCode;
use Rollgate\Evaluation\Evaluator;
use Rollgate\Evaluation\Resolution;
use Rollgate\Exception\StorageException;
use Rollgate\Store\FlagStore;

/**
 * Reads flags. Never throws: on any failure you get your default value back,
 * with the reason in the Resolution.
 *
 * Use it directly, or through OpenFeature with Rollgate\OpenFeature\RollgateProvider.
 */
final class Rollgate
{
    private readonly Evaluator $evaluator;

    public function __construct(
        private readonly FlagStore $store,
        ?ClockInterface $clock = null,
    ) {
        $this->evaluator = new Evaluator($clock);
    }

    /**
     * Shortcut for boolean flags.
     */
    public function isEnabled(string $flagKey, ?Context $context = null, bool $default = false): bool
    {
        return $this->boolean($flagKey, $default, $context)->value;
    }

    public function boolean(string $flagKey, bool $default, ?Context $context = null): Resolution
    {
        return $this->typed($flagKey, $default, $context, 'boolean', is_bool(...));
    }

    public function string(string $flagKey, string $default, ?Context $context = null): Resolution
    {
        return $this->typed($flagKey, $default, $context, 'string', is_string(...));
    }

    public function integer(string $flagKey, int $default, ?Context $context = null): Resolution
    {
        return $this->typed($flagKey, $default, $context, 'integer', is_int(...));
    }

    public function float(string $flagKey, float $default, ?Context $context = null): Resolution
    {
        $resolution = $this->typed($flagKey, $default, $context, 'number', static fn ($v) => is_float($v) || is_int($v));

        return is_int($resolution->value)
            ? new Resolution($resolution->flagKey, (float) $resolution->value, $resolution->reason, $resolution->variant)
            : $resolution;
    }

    /**
     * @param array<mixed> $default
     */
    public function object(string $flagKey, array $default, ?Context $context = null): Resolution
    {
        return $this->typed($flagKey, $default, $context, 'object', is_array(...));
    }

    /**
     * Evaluates without a type check.
     */
    public function evaluate(string $flagKey, mixed $default, ?Context $context = null): Resolution
    {
        try {
            $flag = $this->store->get($flagKey);
        } catch (StorageException $e) {
            return Resolution::error($flagKey, $default, ErrorCode::General, $e->getMessage());
        }

        return $this->evaluator->evaluate($flag, $flagKey, $default, $context ?? new Context());
    }

    /**
     * @param callable(mixed): bool $isType
     */
    private function typed(string $flagKey, mixed $default, ?Context $context, string $type, callable $isType): Resolution
    {
        $resolution = $this->evaluate($flagKey, $default, $context);
        if (!$resolution->isError() && !$isType($resolution->value)) {
            return Resolution::error($flagKey, $default, ErrorCode::TypeMismatch, sprintf(
                'Flag "%s" variant "%s" is a %s, not a %s.',
                $flagKey,
                $resolution->variant,
                get_debug_type($resolution->value),
                $type,
            ));
        }

        return $resolution;
    }
}
