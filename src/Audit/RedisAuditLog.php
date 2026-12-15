<?php

declare(strict_types=1);

namespace Rollgate\Audit;

use Rollgate\Redis\RedisClient;

/**
 * Keeps the most recent changes in a capped Redis list.
 */
final class RedisAuditLog implements AuditLog
{
    public function __construct(
        private readonly RedisClient $redis,
        private readonly string $prefix = 'rollgate:',
        private readonly int $maxEntries = 1000,
    ) {
        if ($maxEntries < 1) {
            throw new \InvalidArgumentException('The audit log must keep at least one entry.');
        }
    }

    public function record(AuditEntry $entry): void
    {
        $this->redis->pushCapped($this->listKey(), json_encode($entry->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), $this->maxEntries);
    }

    public function latest(int $limit = 50, ?string $flagKey = null): array
    {
        if ($limit < 1) {
            return [];
        }
        // Filtering by flag has to scan the whole (capped) list.
        $raw = $this->redis->lRange($this->listKey(), 0, null === $flagKey ? $limit - 1 : -1);
        $entries = [];
        foreach ($raw as $json) {
            $data = json_decode($json, true);
            if (!is_array($data)) {
                continue;
            }
            $entry = AuditEntry::fromArray($data);
            if (null !== $flagKey && $entry->flagKey !== $flagKey) {
                continue;
            }
            $entries[] = $entry;
            if (count($entries) >= $limit) {
                break;
            }
        }

        return $entries;
    }

    private function listKey(): string
    {
        return $this->prefix.'audit';
    }
}
