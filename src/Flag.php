<?php

declare(strict_types=1);

namespace Rollgate;

use Rollgate\Exception\InvalidFlagException;

/**
 * One flag, in the shape of a flagd flag definition.
 *
 * A flag holds named variants, a default variant and optional targeting
 * (a JsonLogic rule that returns a variant name). Turning a flag off is the
 * kill switch: evaluation then returns the caller's default value.
 *
 * @see https://flagd.dev/reference/flag-definitions/
 */
final class Flag
{
    public const STATE_ENABLED = 'ENABLED';
    public const STATE_DISABLED = 'DISABLED';

    private const KEY_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.\-]{0,199}$/';

    /**
     * @param array<string, mixed>      $variants  variant name => value
     * @param array<mixed>|null          $targeting JsonLogic rule, null for none
     * @param array<string, scalar|null> $metadata  free-form metadata (description, owner, ...)
     */
    public function __construct(
        public readonly string $key,
        public readonly bool $enabled,
        public readonly array $variants,
        public readonly ?string $defaultVariant,
        public readonly ?array $targeting = null,
        public readonly array $metadata = [],
    ) {
        if (!preg_match(self::KEY_PATTERN, $key)) {
            throw new InvalidFlagException(sprintf('Invalid flag key "%s": use letters, digits, "_", "." and "-" (max 200 chars).', $key));
        }
        if ([] === $variants) {
            throw new InvalidFlagException(sprintf('Flag "%s" needs at least one variant.', $key));
        }
        foreach ($variants as $name => $value) {
            if (!is_string($name) || '' === $name) {
                throw new InvalidFlagException(sprintf('Flag "%s" has a variant without a name.', $key));
            }
            if (!self::isValidValue($value)) {
                throw new InvalidFlagException(sprintf('Variant "%s" of flag "%s" must be a boolean, string, number or object.', $name, $key));
            }
        }
        if (null !== $defaultVariant && !array_key_exists($defaultVariant, $variants)) {
            throw new InvalidFlagException(sprintf('Default variant "%s" of flag "%s" is not one of its variants (%s).', $defaultVariant, $key, implode(', ', array_keys($variants))));
        }
        if ([] === $targeting) {
            throw new InvalidFlagException(sprintf('Targeting of flag "%s" is empty; use null for none.', $key));
        }
    }

    /**
     * A boolean flag with "on" and "off" variants.
     *
     * @param array<string, scalar|null> $metadata
     */
    public static function boolean(string $key, bool $on = false, array $metadata = []): self
    {
        return new self($key, true, ['on' => true, 'off' => false], $on ? 'on' : 'off', null, $metadata);
    }

    /**
     * Builds a flag from a flagd flag definition (the value under "flags.<key>").
     *
     * @param array<string, mixed> $definition
     */
    public static function fromArray(string $key, array $definition): self
    {
        $state = $definition['state'] ?? self::STATE_ENABLED;
        if (!in_array($state, [self::STATE_ENABLED, self::STATE_DISABLED], true)) {
            throw new InvalidFlagException(sprintf('Flag "%s" has an invalid state; expected ENABLED or DISABLED.', $key));
        }
        $variants = $definition['variants'] ?? null;
        if (!is_array($variants)) {
            throw new InvalidFlagException(sprintf('Flag "%s" is missing "variants".', $key));
        }
        $default = $definition['defaultVariant'] ?? null;
        if (null !== $default && !is_string($default)) {
            throw new InvalidFlagException(sprintf('"defaultVariant" of flag "%s" must be a string or null.', $key));
        }
        $targeting = $definition['targeting'] ?? null;
        if (null !== $targeting && !is_array($targeting)) {
            throw new InvalidFlagException(sprintf('"targeting" of flag "%s" must be a JsonLogic object.', $key));
        }
        $metadata = $definition['metadata'] ?? [];
        if (!is_array($metadata)) {
            throw new InvalidFlagException(sprintf('"metadata" of flag "%s" must be an object.', $key));
        }

        return new self($key, self::STATE_ENABLED === $state, $variants, $default, [] === $targeting ? null : $targeting, $metadata);
    }

    /**
     * @return array<string, mixed> the flagd flag definition
     */
    public function toArray(): array
    {
        $definition = [
            'state' => $this->enabled ? self::STATE_ENABLED : self::STATE_DISABLED,
            'variants' => $this->variants,
            'defaultVariant' => $this->defaultVariant,
        ];
        if (null !== $this->targeting) {
            $definition['targeting'] = $this->targeting;
        }
        if ([] !== $this->metadata) {
            $definition['metadata'] = $this->metadata;
        }

        return $definition;
    }

    public function withEnabled(bool $enabled): self
    {
        return new self($this->key, $enabled, $this->variants, $this->defaultVariant, $this->targeting, $this->metadata);
    }

    /**
     * @param array<mixed>|null $targeting
     */
    public function withTargeting(?array $targeting): self
    {
        return new self($this->key, $this->enabled, $this->variants, $this->defaultVariant, $targeting, $this->metadata);
    }

    public function withDefaultVariant(?string $variant): self
    {
        return new self($this->key, $this->enabled, $this->variants, $variant, $this->targeting, $this->metadata);
    }

    /**
     * @param array<string, scalar|null> $metadata
     */
    public function withMetadata(array $metadata): self
    {
        return new self($this->key, $this->enabled, $this->variants, $this->defaultVariant, $this->targeting, $metadata);
    }

    private static function isValidValue(mixed $value): bool
    {
        return is_bool($value) || is_string($value) || is_int($value) || is_float($value) || is_array($value);
    }
}
