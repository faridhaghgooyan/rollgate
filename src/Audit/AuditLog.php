<?php

declare(strict_types=1);

namespace Rollgate\Audit;

interface AuditLog
{
    public function record(AuditEntry $entry): void;

    /**
     * @return list<AuditEntry> newest first
     */
    public function latest(int $limit = 50, ?string $flagKey = null): array;
}
