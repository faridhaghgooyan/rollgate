<?php

declare(strict_types=1);

namespace Rollgate\Audit;

final class InMemoryAuditLog implements AuditLog
{
    /** @var list<AuditEntry> newest first */
    private array $entries = [];

    public function record(AuditEntry $entry): void
    {
        array_unshift($this->entries, $entry);
    }

    public function latest(int $limit = 50, ?string $flagKey = null): array
    {
        $entries = null === $flagKey
            ? $this->entries
            : array_values(array_filter($this->entries, static fn (AuditEntry $e) => $e->flagKey === $flagKey));

        return array_slice($entries, 0, max(0, $limit));
    }
}
