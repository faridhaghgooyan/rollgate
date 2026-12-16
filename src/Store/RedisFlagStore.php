<?php

declare(strict_types=1);

namespace Rollgate\Store;

use Rollgate\Exception\InvalidFlagException;
use Rollgate\Exception\StorageException;
use Rollgate\Flag;
use Rollgate\Redis\RedisClient;

/**
 * Stores flags in one Redis hash: field = flag key, value = flagd JSON.
 *
 * Reads are memoised for the lifetime of the object (one request in PHP-FPM).
 * Call reset() between jobs in long-running workers; the Symfony bundle does
 * this for you. Writes go straight to Redis, so a kill switch reaches every
 * server on its next request.
 *
 * If Redis fails during a read, later reads fail straight away without
 * trying Redis again until reset(), so an outage costs one timeout per
 * request instead of one per flag.
 */
final class RedisFlagStore implements FlagStore
{
    /** @var array<string, Flag|null> */
    private array $memo = [];
    private bool $complete = false;
    private ?StorageException $failure = null;

    public function __construct(
        private readonly RedisClient $redis,
        private readonly string $prefix = 'rollgate:',
    ) {
    }

    public function get(string $key): ?Flag
    {
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }
        if ($this->complete) {
            return null;
        }
        $json = $this->read(fn () => $this->redis->hGet($this->hashKey(), $key));

        return $this->memo[$key] = null === $json ? null : $this->decode($key, $json);
    }

    public function all(): array
    {
        if (!$this->complete) {
            $this->memo = [];
            foreach ($this->read(fn () => $this->redis->hGetAll($this->hashKey())) as $key => $json) {
                $this->memo[(string) $key] = $this->decode((string) $key, $json);
            }
            $this->complete = true;
        }
        $flags = array_filter($this->memo);
        ksort($flags, SORT_STRING);

        return $flags;
    }

    public function save(Flag $flag): void
    {
        $this->redis->hSet($this->hashKey(), $flag->key, json_encode($flag->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
        $this->memo[$flag->key] = $flag;
    }

    public function delete(string $key): bool
    {
        $deleted = $this->redis->hDel($this->hashKey(), $key);
        $this->memo[$key] = null;

        return $deleted;
    }

    /**
     * Forgets memoised reads, so the next read goes to Redis.
     */
    public function reset(): void
    {
        $this->memo = [];
        $this->complete = false;
        $this->failure = null;
    }

    /**
     * @template T
     *
     * @param callable(): T $command
     *
     * @return T
     */
    private function read(callable $command): mixed
    {
        if (null !== $this->failure) {
            throw new StorageException('Redis was unavailable earlier in this request: '.$this->failure->getMessage(), 0, $this->failure);
        }
        try {
            return $command();
        } catch (StorageException $e) {
            $this->failure = $e;

            throw $e;
        }
    }

    private function hashKey(): string
    {
        return $this->prefix.'flags';
    }

    private function decode(string $key, string $json): Flag
    {
        try {
            $definition = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($definition)) {
                throw new InvalidFlagException('not a JSON object');
            }

            return Flag::fromArray($key, $definition);
        } catch (\JsonException|InvalidFlagException $e) {
            throw new StorageException(sprintf('Flag "%s" in Redis is not a valid flag: %s', $key, $e->getMessage()), 0, $e);
        }
    }
}
