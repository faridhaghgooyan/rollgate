<?php

declare(strict_types=1);

namespace Rollgate\Evaluation;

use Psr\Clock\ClockInterface;
use Rollgate\Flag;
use Rollgate\Exception\TargetingException;
use Rollgate\Targeting\JsonLogic;

/**
 * Turns a flag and a context into a value. Pure: no storage, no I/O.
 *
 * Follows flagd's rules: a disabled flag returns the caller's default;
 * targeting that names a variant wins; otherwise the flag's default variant;
 * and with no default variant, the caller's default.
 */
final class Evaluator
{
    private readonly JsonLogic $logic;

    public function __construct(private readonly ?ClockInterface $clock = null)
    {
        $this->logic = new JsonLogic();
    }

    public function evaluate(?Flag $flag, string $flagKey, mixed $default, Context $context = new Context()): Resolution
    {
        if (null === $flag) {
            return Resolution::error($flagKey, $default, ErrorCode::FlagNotFound, sprintf('Flag "%s" does not exist.', $flagKey));
        }
        if (!$flag->enabled) {
            return new Resolution($flagKey, $default, Reason::DISABLED);
        }

        if (null === $flag->targeting) {
            return $this->variant($flag, $flag->defaultVariant, $default, Reason::STATIC);
        }

        try {
            $now = $this->clock?->now()->getTimestamp() ?? time();
            $result = $this->logic->evaluate($flag->targeting, $context->toRuleData($flag->key, $now));
        } catch (TargetingException $e) {
            return Resolution::error($flagKey, $default, ErrorCode::ParseError, $e->getMessage());
        }

        if (null === $result) {
            return $this->variant($flag, $flag->defaultVariant, $default, Reason::DEFAULT);
        }
        if (is_bool($result)) {
            $result = $result ? 'true' : 'false';
        }
        if (!is_string($result) || !array_key_exists($result, $flag->variants)) {
            return Resolution::error($flagKey, $default, ErrorCode::General, sprintf(
                'Targeting of flag "%s" returned %s, which is not one of its variants.',
                $flag->key,
                is_scalar($result) ? '"'.$result.'"' : get_debug_type($result),
            ));
        }

        return $this->variant($flag, $result, $default, $this->logic->wasSplit() ? Reason::SPLIT : Reason::TARGETING_MATCH);
    }

    private function variant(Flag $flag, ?string $variant, mixed $default, string $reason): Resolution
    {
        if (null === $variant) {
            return new Resolution($flag->key, $default, Reason::DEFAULT);
        }

        return new Resolution($flag->key, $flag->variants[$variant], $reason, $variant);
    }
}
