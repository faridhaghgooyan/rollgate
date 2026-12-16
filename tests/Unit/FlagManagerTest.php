<?php

declare(strict_types=1);

namespace Rollgate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Rollgate\Audit\AuditEntry;
use Rollgate\Audit\InMemoryAuditLog;
use Rollgate\Evaluation\Context;
use Rollgate\Exception\FlagNotFoundException;
use Rollgate\Exception\InvalidFlagException;
use Rollgate\Flag;
use Rollgate\FlagManager;
use Rollgate\Rollgate;
use Rollgate\Store\InMemoryFlagStore;
use Rollgate\Tests\Fixtures\FrozenClock;

final class FlagManagerTest extends TestCase
{
    private InMemoryFlagStore $store;
    private InMemoryAuditLog $audit;
    private FlagManager $manager;

    protected function setUp(): void
    {
        $this->store = new InMemoryFlagStore();
        $this->audit = new InMemoryAuditLog();
        $this->manager = new FlagManager($this->store, $this->audit, new FrozenClock());
    }

    public function testSaveRecordsCreateThenUpdate(): void
    {
        $this->manager->save(Flag::boolean('a'), 'ana');
        $this->manager->save(Flag::boolean('a', true), 'ana', 'launch');

        [$update, $create] = $this->audit->latest();
        self::assertSame(AuditEntry::CREATED, $create->action);
        self::assertNull($create->before);
        self::assertSame(AuditEntry::UPDATED, $update->action);
        self::assertSame('off', $update->before['defaultVariant'] ?? null);
        self::assertSame('on', $update->after['defaultVariant'] ?? null);
        self::assertSame('ana', $update->actor);
        self::assertSame('launch', $update->comment);
        self::assertSame('2026-01-01T12:00:00+00:00', $update->at->format('c'));
    }

    public function testKillSwitch(): void
    {
        $rollgate = new Rollgate($this->store);
        $this->manager->save(Flag::boolean('a', true));
        self::assertTrue($rollgate->isEnabled('a'));

        $this->manager->disable('a', 'oncall', 'incident');
        self::assertFalse($rollgate->isEnabled('a'));
        self::assertSame(AuditEntry::DISABLED, $this->audit->latest(1)[0]->action);

        $this->manager->enable('a');
        self::assertTrue($rollgate->isEnabled('a'));
        self::assertSame(AuditEntry::ENABLED, $this->audit->latest(1)[0]->action);
    }

    public function testRollout(): void
    {
        $rollgate = new Rollgate($this->store);
        $this->manager->save(Flag::boolean('a'));

        $this->manager->rollout('a', 12.5);

        self::assertSame(['fractional' => [['on', 1250], ['off', 8750]]], $this->manager->get('a')->targeting);
        $on = 0;
        for ($i = 0; $i < 4_000; ++$i) {
            $on += (int) $rollgate->isEnabled('a', Context::for('user-'.$i));
        }
        self::assertEqualsWithDelta(500, $on, 80);
        self::assertSame(AuditEntry::ROLLOUT, $this->audit->latest(1)[0]->action);
    }

    public function testRolloutKeepsOtherRules(): void
    {
        $rollgate = new Rollgate($this->store);
        $staff = ['if' => [['ends_with' => [['var' => 'email'], '@example.com']], 'on', null]];
        $this->manager->save(Flag::boolean('a')->withTargeting($staff));

        $this->manager->rollout('a', 0);

        self::assertSame(['or' => [$staff, ['fractional' => [['on', 0], ['off', 10_000]]]]], $this->manager->get('a')->targeting);
        self::assertTrue($rollgate->isEnabled('a', Context::for('u1', ['email' => 'ana@example.com'])));
        self::assertFalse($rollgate->isEnabled('a', Context::for('u1', ['email' => 'bob@gmail.com'])));

        // A second rollout only changes the percentage.
        $this->manager->rollout('a', 100);
        self::assertSame(['or' => [$staff, ['fractional' => [['on', 10_000], ['off', 0]]]]], $this->manager->get('a')->targeting);
        self::assertTrue($rollgate->isEnabled('a', Context::for('u1', ['email' => 'bob@gmail.com'])));
    }

    public function testRolloutReplacesANestedFractionalRule(): void
    {
        $targeting = ['if' => [['==' => [['var' => 'plan'], 'pro']], 'on', ['fractional' => [['on', 10], ['off', 90]]]]];
        $this->manager->save(Flag::boolean('a')->withTargeting($targeting));

        $this->manager->rollout('a', 25);

        self::assertSame(['if' => [['==' => [['var' => 'plan'], 'pro']], 'on', ['fractional' => [['on', 2500], ['off', 7500]]]]], $this->manager->get('a')->targeting);
    }

    public function testRolloutRefusesToGuessBetweenTwoFractionalRules(): void
    {
        $this->manager->save(Flag::boolean('a')->withTargeting(['if' => [['var' => 'beta'], ['fractional' => [['on', 1], ['off', 1]]], ['fractional' => [['on', 1], ['off', 9]]]]]));

        $this->expectException(InvalidFlagException::class);
        $this->expectExceptionMessage('2 fractional rules');

        $this->manager->rollout('a', 50);
    }

    public function testRolloutOfZeroAndHundred(): void
    {
        $rollgate = new Rollgate($this->store);
        $this->manager->save(Flag::boolean('a'));

        $this->manager->rollout('a', 100);
        self::assertTrue($rollgate->isEnabled('a', Context::for('u')));

        $this->manager->rollout('a', 0);
        self::assertFalse($rollgate->isEnabled('a', Context::for('u')));
    }

    public function testRolloutValidates(): void
    {
        $this->manager->save(Flag::boolean('a'));

        try {
            $this->manager->rollout('a', 101);
            self::fail('Expected an exception');
        } catch (\InvalidArgumentException) {
        }

        $this->expectException(InvalidFlagException::class);
        $this->manager->rollout('a', 10, 'blue');
    }

    public function testDelete(): void
    {
        $this->manager->save(Flag::boolean('a'));
        $this->manager->delete('a', 'ana');

        self::assertNull($this->store->get('a'));
        $entry = $this->audit->latest(1)[0];
        self::assertSame(AuditEntry::DELETED, $entry->action);
        self::assertNull($entry->after);
        self::assertNotNull($entry->before);
    }

    public function testUnknownFlag(): void
    {
        $this->expectException(FlagNotFoundException::class);

        $this->manager->disable('nope');
    }

    public function testImportSkipsUnchangedFlags(): void
    {
        $json = '{"flags": {"a": {"variants": {"on": true, "off": false}, "defaultVariant": "off"}, "b": {"variants": {"x": "1"}, "defaultVariant": "x"}}}';

        self::assertSame(2, $this->manager->import($json, 'ci'));
        self::assertSame(0, $this->manager->import($json, 'ci'));
        self::assertCount(2, $this->audit->latest());
        self::assertSame('import', $this->audit->latest()[0]->comment);
    }

    public function testExportImportRoundTrip(): void
    {
        $this->manager->save(Flag::boolean('a', true));
        $this->manager->rollout('a', 50);
        $json = $this->manager->export();

        $other = new FlagManager(new InMemoryFlagStore());
        $other->import($json);

        self::assertEquals($this->manager->all(), $other->all());
    }
}
