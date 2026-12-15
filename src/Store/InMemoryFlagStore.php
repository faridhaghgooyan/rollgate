<?php

declare(strict_types=1);

namespace Rollgate\Store;

use Rollgate\Flag;

/**
 * Keeps flags in a PHP array. Handy in tests and for static flag sets.
 */
final class InMemoryFlagStore implements FlagStore
{
    /** @var array<string, Flag> */
    private array $flags = [];

    /**
     * @param iterable<Flag> $flags
     */
    public function __construct(iterable $flags = [])
    {
        foreach ($flags as $flag) {
            $this->save($flag);
        }
    }

    public function get(string $key): ?Flag
    {
        return $this->flags[$key] ?? null;
    }

    public function all(): array
    {
        $flags = $this->flags;
        ksort($flags, SORT_STRING);

        return $flags;
    }

    public function save(Flag $flag): void
    {
        $this->flags[$flag->key] = $flag;
    }

    public function delete(string $key): bool
    {
        if (!isset($this->flags[$key])) {
            return false;
        }
        unset($this->flags[$key]);

        return true;
    }
}
