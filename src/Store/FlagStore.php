<?php

declare(strict_types=1);

namespace Rollgate\Store;

use Rollgate\Flag;

/**
 * Where flags live.
 *
 * Implementations throw Rollgate\Exception\StorageException when the backend
 * fails or holds data that is not a valid flag.
 */
interface FlagStore
{
    public function get(string $key): ?Flag;

    /**
     * @return array<string, Flag> keyed by flag key, sorted by key
     */
    public function all(): array;

    public function save(Flag $flag): void;

    /**
     * @return bool whether a flag was deleted
     */
    public function delete(string $key): bool;
}
