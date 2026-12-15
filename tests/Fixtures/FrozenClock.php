<?php

declare(strict_types=1);

namespace Rollgate\Tests\Fixtures;

use Psr\Clock\ClockInterface;

final class FrozenClock implements ClockInterface
{
    public function __construct(private \DateTimeImmutable $now = new \DateTimeImmutable('2026-01-01T12:00:00+00:00'))
    {
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }
}
