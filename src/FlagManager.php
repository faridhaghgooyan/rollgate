<?php

declare(strict_types=1);

namespace Rollgate;

use Psr\Clock\ClockInterface;
use Rollgate\Audit\AuditEntry;
use Rollgate\Audit\AuditLog;
use Rollgate\Audit\NullAuditLog;
use Rollgate\Exception\FlagNotFoundException;
use Rollgate\Exception\InvalidFlagException;
use Rollgate\Store\FlagStore;

/**
 * Changes flags and records every change in the audit log.
 *
 * Use this, not the store, from admin screens and commands.
 */
final class FlagManager
{
    public function __construct(
        private readonly FlagStore $store,
        private readonly AuditLog $audit = new NullAuditLog(),
        private readonly ?ClockInterface $clock = null,
    ) {
    }

    public function get(string $key): Flag
    {
        return $this->store->get($key) ?? throw new FlagNotFoundException(sprintf('Flag "%s" does not exist.', $key));
    }

    /**
     * @return array<string, Flag>
     */
    public function all(): array
    {
        return $this->store->all();
    }

    /**
     * Creates or replaces a flag.
     */
    public function save(Flag $flag, ?string $actor = null, ?string $comment = null): void
    {
        $before = $this->store->get($flag->key);
        $this->write($flag, $before, null === $before ? AuditEntry::CREATED : AuditEntry::UPDATED, $actor, $comment);
    }

    public function delete(string $key, ?string $actor = null, ?string $comment = null): void
    {
        $before = $this->get($key);
        $this->store->delete($key);
        $this->log($key, AuditEntry::DELETED, $before, null, $actor, $comment);
    }

    /**
     * The kill switch: every evaluation returns the caller's default value.
     */
    public function disable(string $key, ?string $actor = null, ?string $comment = null): void
    {
        $before = $this->get($key);
        $this->write($before->withEnabled(false), $before, AuditEntry::DISABLED, $actor, $comment);
    }

    public function enable(string $key, ?string $actor = null, ?string $comment = null): void
    {
        $before = $this->get($key);
        $this->write($before->withEnabled(true), $before, AuditEntry::ENABLED, $actor, $comment);
    }

    /**
     * Serves $variant to $percent% of targeting keys and $otherwise to the
     * rest. A user stays in the same bucket as the percentage grows, so
     * going from 10% to 25% only adds users.
     *
     * Other targeting rules are kept: if the flag already has a fractional
     * rule, only that rule changes; otherwise the existing rules run first
     * and the rollout applies to everyone they leave undecided (a rule
     * result of null or false counts as undecided). Contexts
     * without a targeting key get the flag's default variant.
     */
    public function rollout(string $key, float $percent, string $variant = 'on', string $otherwise = 'off', ?string $actor = null, ?string $comment = null): void
    {
        if ($percent < 0 || $percent > 100) {
            throw new \InvalidArgumentException('A rollout percentage must be between 0 and 100.');
        }
        $before = $this->get($key);
        foreach ([$variant, $otherwise] as $name) {
            if (!array_key_exists($name, $before->variants)) {
                throw new InvalidFlagException(sprintf('Flag "%s" has no variant "%s".', $key, $name));
            }
        }
        // Weights out of 10,000 allow rollouts in steps of 0.01%.
        $on = (int) round($percent * 100);
        $fractional = ['fractional' => [[$variant, $on], [$otherwise, 10_000 - $on]]];

        $this->write($before->withTargeting(self::withRollout($before->targeting, $fractional, $key)), $before, AuditEntry::ROLLOUT, $actor, $comment);
    }

    /**
     * @param array<mixed>|null $targeting
     * @param array<mixed>      $fractional
     *
     * @return array<mixed>
     */
    private static function withRollout(?array $targeting, array $fractional, string $key): array
    {
        if (null === $targeting) {
            return $fractional;
        }
        $found = 0;
        $replaced = self::replaceFractional($targeting, $fractional, $found);
        if ($found > 1) {
            throw new InvalidFlagException(sprintf('Flag "%s" has %d fractional rules; edit its targeting directly to change one.', $key, $found));
        }
        if (1 === $found) {
            return $replaced;
        }

        // Existing rules decide first; the rollout covers whoever they leave undecided.
        return ['or' => [$targeting, $fractional]];
    }

    /**
     * @param array<mixed> $rule
     * @param array<mixed> $fractional
     *
     * @return array<mixed>
     */
    private static function replaceFractional(array $rule, array $fractional, int &$found): array
    {
        if (1 === count($rule) && array_key_exists('fractional', $rule)) {
            ++$found;

            return $fractional;
        }
        foreach ($rule as $k => $value) {
            if (is_array($value)) {
                $rule[$k] = self::replaceFractional($value, $fractional, $found);
            }
        }

        return $rule;
    }

    /**
     * Imports flags from a flagd document, creating or replacing each one.
     *
     * @return int how many flags changed
     */
    public function import(string $json, ?string $actor = null): int
    {
        $changed = 0;
        foreach (FlagdDocument::parse($json) as $flag) {
            $before = $this->store->get($flag->key);
            if (null !== $before && $before->toArray() === $flag->toArray()) {
                continue;
            }
            $this->write($flag, $before, null === $before ? AuditEntry::CREATED : AuditEntry::UPDATED, $actor, 'import');
            ++$changed;
        }

        return $changed;
    }

    public function export(): string
    {
        return FlagdDocument::dump($this->store->all());
    }

    private function write(Flag $flag, ?Flag $before, string $action, ?string $actor, ?string $comment): void
    {
        $this->store->save($flag);
        $this->log($flag->key, $action, $before, $flag, $actor, $comment);
    }

    private function log(string $key, string $action, ?Flag $before, ?Flag $after, ?string $actor, ?string $comment): void
    {
        $this->audit->record(new AuditEntry(
            $key,
            $action,
            $this->clock?->now() ?? new \DateTimeImmutable(),
            $actor,
            $before?->toArray(),
            $after?->toArray(),
            $comment,
        ));
    }
}
