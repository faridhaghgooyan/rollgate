<?php

declare(strict_types=1);

namespace Rollgate\Evaluation;

/**
 * The outcome of evaluating one flag.
 */
final class Resolution
{
    public function __construct(
        public readonly string $flagKey,
        public readonly mixed $value,
        public readonly string $reason,
        public readonly ?string $variant = null,
        public readonly ?ErrorCode $errorCode = null,
        public readonly ?string $errorMessage = null,
    ) {
    }

    public static function error(string $flagKey, mixed $default, ErrorCode $code, string $message): self
    {
        return new self($flagKey, $default, Reason::ERROR, null, $code, $message);
    }

    public function isError(): bool
    {
        return null !== $this->errorCode;
    }
}
