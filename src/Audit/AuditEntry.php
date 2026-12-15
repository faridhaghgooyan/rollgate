<?php

declare(strict_types=1);

namespace Rollgate\Audit;

/**
 * One change to one flag: who did what, when, and the flag before and after.
 */
final class AuditEntry
{
    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const DELETED = 'deleted';
    public const DISABLED = 'disabled';
    public const ENABLED = 'enabled';
    public const ROLLOUT = 'rollout';

    /**
     * @param array<string, mixed>|null $before flagd definition before the change, null if it did not exist
     * @param array<string, mixed>|null $after  flagd definition after the change, null if deleted
     */
    public function __construct(
        public readonly string $flagKey,
        public readonly string $action,
        public readonly \DateTimeImmutable $at,
        public readonly ?string $actor = null,
        public readonly ?array $before = null,
        public readonly ?array $after = null,
        public readonly ?string $comment = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'flag' => $this->flagKey,
            'action' => $this->action,
            'at' => $this->at->format(\DateTimeInterface::RFC3339_EXTENDED),
            'actor' => $this->actor,
            'before' => $this->before,
            'after' => $this->after,
            'comment' => $this->comment,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['flag'] ?? ''),
            (string) ($data['action'] ?? ''),
            new \DateTimeImmutable((string) ($data['at'] ?? 'now')),
            isset($data['actor']) ? (string) $data['actor'] : null,
            isset($data['before']) && is_array($data['before']) ? $data['before'] : null,
            isset($data['after']) && is_array($data['after']) ? $data['after'] : null,
            isset($data['comment']) ? (string) $data['comment'] : null,
        );
    }
}
