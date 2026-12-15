<?php

declare(strict_types=1);

namespace Rollgate\Evaluation;

/**
 * Who or what a flag is being evaluated for.
 *
 * The targeting key (usually a user or account id) drives percentage
 * rollouts; attributes feed targeting rules.
 */
final class Context
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly ?string $targetingKey = null,
        public readonly array $attributes = [],
    ) {
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function for(?string $targetingKey, array $attributes = []): self
    {
        return new self($targetingKey, $attributes);
    }

    /**
     * The data JsonLogic rules see: attributes, plus "targetingKey" and
     * "$flagd" with the flag key and the evaluation timestamp, as in flagd.
     *
     * @return array<string, mixed>
     */
    public function toRuleData(string $flagKey, int $timestamp): array
    {
        $data = $this->attributes;
        if (null !== $this->targetingKey) {
            $data['targetingKey'] = $this->targetingKey;
        }
        $data['$flagd'] = ['flagKey' => $flagKey, 'timestamp' => $timestamp];

        return $data;
    }
}
