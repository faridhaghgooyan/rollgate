<?php

declare(strict_types=1);

namespace Rollgate\Audit;

final class NullAuditLog implements AuditLog
{
    public function record(AuditEntry $entry): void
    {
    }

    public function latest(int $limit = 50, ?string $flagKey = null): array
    {
        return [];
    }
}
