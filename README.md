# Rollgate

[![CI](https://github.com/faridhaghgooyan/rollgate/actions/workflows/ci.yml/badge.svg)](https://github.com/faridhaghgooyan/rollgate/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/php-8.2%20%E2%80%93%208.5-777bb4)](composer.json)
[![Symfony](https://img.shields.io/badge/symfony-6.4%20%7C%207%20%7C%208-black)](#symfony)
[![Packagist](https://img.shields.io/packagist/v/rollgate/rollgate)](https://packagist.org/packages/rollgate/rollgate)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

Self-hosted feature flags for PHP, stored in the Redis you already run. Sticky percentage rollouts, instant kill switches and an audit log, built on OpenFeature with Symfony support.

> **Status: v0.1, early.** The core, the OpenFeature provider and the Symfony bundle work and are tested. The admin UI and the Laravel Pennant driver are next. Expect breaking changes before 1.0.

## Quick start

With Symfony and a Redis on `localhost`:

```bash
composer require rollgate/rollgate symfony/cache
```

```php
// config/bundles.php
Rollgate\Bridge\Symfony\RollgateBundle::class => ['all' => true],
```

```yaml
# config/packages/rollgate.yaml
rollgate:
    dsn: 'redis://localhost:6379'
```

Create a flag and roll it out to 10% of users:

```bash
echo '{"flags": {"new-checkout": {"variants": {"on": true, "off": false}, "defaultVariant": "off"}}}' \
  | bin/console rollgate:import -
bin/console rollgate:rollout new-checkout 10 -m "Start small"
```

Check it in your code:

```php
use Rollgate\Evaluation\Context;
use Rollgate\Rollgate;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

final class CheckoutController extends AbstractController
{
    public function __construct(private Rollgate $flags) {}

    public function __invoke(): Response
    {
        $user = $this->getUser();
        if ($this->flags->isEnabled('new-checkout', Context::for($user->getUserIdentifier()))) {
            return $this->newCheckout();
        }

        return $this->oldCheckout();
    }
}
```

The same user always gets the same answer. Raise the rollout with `rollgate:rollout new-checkout 50`, and if something breaks, turn it off everywhere with `rollgate:kill new-checkout`.

## Why Rollgate

[OpenFeature](https://openfeature.dev) gives PHP a standard API for checking feature flags, and frameworks are adding their own ways to check them. What's usually missing is a place where flags live, change at runtime and leave a trail. Rollgate is that layer, and it fits in the Redis you already run:

- **Your Redis, no new service.** Flags live in one Redis hash. Reading a flag is one `HGET`, memoised for the rest of the request.
- **Gradual rollouts that stick.** Serve a feature to 10% of users, then 25%, then everyone. Each user is hashed into a stable bucket, so they get the same answer on every request and every server, and raising the percentage only ever adds users.
- **Instant kill switches.** Turn a flag off and every server sees it on its next request. Callers get the default value they passed in.
- **Targeting rules.** Switch on by plan, country, email domain, app version or any attribute you pass.
- **Audit log.** Every change records who, when, why, and the flag before and after.
- **Standard flag format.** Flags use the [flagd](https://flagd.dev/reference/flag-definitions/) JSON schema, so you can keep them in git, import them, and move to or from flagd.

### Compared with the alternatives

| | Where flags live | Runtime rollouts and kill switch | Audit log | Extra service to run |
| --- | --- | --- | --- | --- |
| **Rollgate** | Your Redis | Yes, from the CLI (admin UI planned) | Yes | None |
| Flags in config or env vars | Your code | No, needs a deploy | Git history | None |
| [Laravel Pennant](https://laravel.com/docs/pennant) | Your database, per user | Rollouts written in code, so changes need a deploy | No | None |
| [Unleash](https://www.getunleash.io), [Flagsmith](https://www.flagsmith.com) self-hosted | Their server and its Postgres | Yes, with a full UI | Yes | A server, a database and an SDK |
| [flagd](https://flagd.dev) | Files or Kubernetes resources | Yes, by editing the source | No | A daemon your app talks to |
| Hosted ([LaunchDarkly](https://launchdarkly.com), [ConfigCat](https://configcat.com) and others) | Their cloud | Yes, with a full UI | Yes | None, but a monthly bill and your data off-site |

Pick Rollgate if you are a PHP team that already runs Redis and wants runtime control of rollouts without another service or subscription. Pick Unleash or a hosted service if you need experiments and analytics, many languages, or a polished UI for non-developers today. Because Rollgate is an OpenFeature provider and uses the flagd flag format, moving to or from any of these later is a provider swap and a flag export, not a rewrite.

## Install

```bash
composer require rollgate/rollgate
```

You need PHP 8.2+ and Redis, through either the [phpredis](https://github.com/phpredis/phpredis) extension or [Predis](https://github.com/predis/predis).

## Symfony

Register the bundle:

```php
// config/bundles.php
return [
    // ...
    Rollgate\Bridge\Symfony\RollgateBundle::class => ['all' => true],
];
```

Point it at Redis:

```yaml
# config/packages/rollgate.yaml
rollgate:
    dsn: '%env(REDIS_URL)%'   # needs symfony/cache
    # or reuse a connection you already have:
    # client: 'snc_redis.default'
```

Load some flags, here from the example file in this repo:

```bash
bin/console rollgate:import examples/flags.json
```

Then read them through OpenFeature. The bundle registers Rollgate as the global OpenFeature provider when the kernel boots:

```php
use OpenFeature\OpenFeatureAPI;
use OpenFeature\implementation\flags\Attributes;
use OpenFeature\implementation\flags\EvaluationContext;

$flags = OpenFeatureAPI::getInstance()->getClient();
$context = new EvaluationContext($user->getId(), new Attributes([
    'email' => $user->getEmail(),
    'plan' => $user->getPlan(),
    'country' => $user->getCountry(),
]));

if ($flags->getBooleanValue('new-checkout', false, $context)) {
    // ...
}
$maxUpload = $flags->getIntegerValue('max-upload-mb', 10, $context);
```

Or skip OpenFeature and autowire `Rollgate\Rollgate`:

```php
use Rollgate\Evaluation\Context;
use Rollgate\Rollgate;

public function __construct(private Rollgate $flags) {}

$on = $this->flags->isEnabled('new-checkout', Context::for($user->getId(), ['plan' => 'pro']));

$result = $this->flags->string('search-backend', 'mysql', Context::for($userId, ['country' => 'NL']));
$result->value;   // "meilisearch"
$result->variant; // "new"
$result->reason;  // "TARGETING_MATCH"
```

Reading a flag never throws. If Redis is down or a flag is missing or broken, you get your default value back and the reason says why.

### Commands

| Command | What it does |
| --- | --- |
| `rollgate:list` | All flags with their state, default and targeting |
| `rollgate:show <key>` | One flag as flagd JSON |
| `rollgate:rollout <key> <percent>` | Serve `on` to that share of users (`--variant`, `--otherwise` to pick others) |
| `rollgate:disable <key>` (alias `rollgate:kill`) | Kill switch: callers get their default value |
| `rollgate:enable <key>` | Turn it back on |
| `rollgate:import <file>` | Create or update flags from a flagd file (`-` reads stdin) |
| `rollgate:export` | Print every flag as a flagd file |
| `rollgate:history [key]` | Recent changes from the audit log |

Changing commands take `--actor` and `-m "why"` for the audit log:

```bash
bin/console rollgate:kill new-checkout -m "Payment errors, see INC-142"
```

### Configuration

```yaml
rollgate:
    dsn: ~                  # Redis DSN; or
    client: ~               # id of a \Redis, \RedisCluster or Predis service
    prefix: 'rollgate:'     # prefix for every Redis key
    audit:
        enabled: true
        max_entries: 1000   # older changes are dropped
    openfeature:
        set_provider: true  # register as the global OpenFeature provider on boot
```

Services you can autowire: `Rollgate\Rollgate` (read), `Rollgate\FlagManager` (change, with audit), `Rollgate\OpenFeature\RollgateProvider`, `Rollgate\Store\FlagStore` and `Rollgate\Audit\AuditLog`.

In long-running workers (Messenger, RoadRunner, FrankenPHP worker mode) the bundle clears memoised flags between messages and requests through Symfony's `kernel.reset`, so kill switches still apply right away.

## Without a framework

```php
use OpenFeature\OpenFeatureAPI;
use Rollgate\Audit\RedisAuditLog;
use Rollgate\Flag;
use Rollgate\FlagManager;
use Rollgate\OpenFeature\RollgateProvider;
use Rollgate\Redis\RedisClients;
use Rollgate\Rollgate;
use Rollgate\Store\RedisFlagStore;

$redis = new Redis();
$redis->connect('127.0.0.1');
$client = RedisClients::wrap($redis); // or a Predis\Client

$store = new RedisFlagStore($client);
$manager = new FlagManager($store, new RedisAuditLog($client));

$manager->save(Flag::boolean('new-checkout'), actor: 'farid');
$manager->rollout('new-checkout', 10, actor: 'farid', comment: 'Start small');

OpenFeatureAPI::getInstance()->setProvider(new RollgateProvider(new Rollgate($store)));
```

`RedisFlagStore` memoises reads for its own lifetime. Create one per request, or call `$store->reset()` between jobs in a long-running process.

## Flags

A flag is a [flagd flag definition](https://flagd.dev/reference/flag-definitions/): named variants, a default variant, and optional targeting written in [JsonLogic](https://jsonlogic.com) that returns a variant name.

```json
{
  "state": "ENABLED",
  "variants": { "on": true, "off": false },
  "defaultVariant": "off",
  "targeting": {
    "if": [
      { "ends_with": [{ "var": "email" }, "@example.com"] }, "on",
      { "fractional": [["on", 10], ["off", 90]] }
    ]
  }
}
```

This one is on for staff and for 10% of everyone else.

How a flag resolves:

1. Flag missing: your default, reason `ERROR` (`FLAG_NOT_FOUND`).
2. `state` is `DISABLED`: your default, reason `DISABLED`. This is the kill switch.
3. No targeting: the default variant, reason `STATIC`.
4. Targeting returns a variant name: that variant, reason `TARGETING_MATCH`, or `SPLIT` if a `fractional` rule picked it.
5. Targeting returns `null`: the default variant, reason `DEFAULT`.
6. No default variant: your default.

Rules can use `var`, `missing`, `if`, `==`, `===`, `!=`, `!==`, `!`, `!!`, `and`, `or`, `<`, `<=`, `>`, `>=` (including `{"<": [a, x, b]}`), `in`, `cat` and `substr`, plus flagd's `starts_with`, `ends_with`, `sem_ver` and `fractional`. They can read every context attribute, `targetingKey`, `$flagd.flagKey` and `$flagd.timestamp`. Shared rules under `$evaluators` in a flag file are inlined on import.

### Rollouts

`fractional` hashes the flag key plus the targeting key with 32-bit MurmurHash3 and maps it onto the weights. Users with no targeting key fall through to the default variant. `FlagManager::rollout()` and `rollgate:rollout` write weights out of 10,000, so you can roll out in steps of 0.01%. They keep a flag's other rules. If the flag already has a `fractional` rule, only its weights change. Otherwise the existing rules run first and the rollout covers everyone they leave undecided (a rule that returns `null` or `false`), so "staff always, plus 10% of everyone else" keeps working as you raise the percentage. A flag with more than one `fractional` rule has to be edited directly.

Rollgate follows flagd's `fractional` semantics, but the exact bucket a user lands in is not guaranteed to match flagd's own SDKs.

### Storage

Each flag is stored as flagd JSON in the Redis hash `rollgate:flags`, keyed by flag key. The audit log is a capped list at `rollgate:audit`. Both use the configured prefix.

## Reliability

### When Redis is down

Reading a flag never throws. If Redis can't be reached, every read returns the default value you passed in, with reason `ERROR`, and your application keeps working. So pass the safe value as the default: `false` for a new feature, the old behaviour for a migration.

An outage costs each request at most one timeout, not one per flag: after a failed read, the store skips Redis for the rest of that request (or until `reset()`).

The timeout matters. With `rollgate.dsn`, the Symfony bundle sets connect and read timeouts of 1 second; override them in the DSN, for example `redis://redis:6379?timeout=0.3&read_timeout=0.3`. If you pass your own connection with `rollgate.client` or use Rollgate without a framework, set the timeouts on that connection yourself: Predis waits 5 seconds by default and Symfony's Redis factory 30.

Writes are different: `FlagManager` and the commands throw when Redis is down, because silently dropping a kill switch would be worse than an error.

### Long-running workers

`RedisFlagStore` memoises the flags it has read, so a request reads each flag from Redis once. In PHP-FPM a request is one store, and nothing else is needed.

In Messenger workers, RoadRunner, Swoole or FrankenPHP worker mode, one process serves many jobs. The Symfony bundle tags the store with `kernel.reset`, so Symfony clears it between messages and requests and a kill switch applies to the next job. Without Symfony, call `$store->reset()` at the start of each job.

### Changes are not transactions

Each change writes the flag, then the audit entry, as two Redis commands. If Redis fails in between, the flag changes without an audit entry. Two people changing the same flag at the same moment means the last write wins.

## Audit log

Every change made through `FlagManager` or the commands records the flag key, the action (`created`, `updated`, `deleted`, `disabled`, `enabled`, `rollout`), the time, who made it (`--actor`, by default `cli:<your OS user>`), the optional comment, and the full flag before and after.

- **Retention.** The log keeps the newest `audit.max_entries` changes (default 1,000) and drops older ones. There is no time-based expiry.
- **Durability.** The log lives in Redis, so it is exactly as durable as your Redis persistence. With RDB snapshots only, a crash can lose the last few minutes of changes; turn on AOF if that matters to you.
- **Tamper resistance.** It is a record for your team, not a compliance control. Anyone with write access to that Redis can change or delete entries, and changes made directly in Redis, without Rollgate, are not logged at all. If you need a tamper-evident trail, implement `Rollgate\Audit\AuditLog` to also send each entry to an append-only store you control (your log pipeline or SIEM), and register it as the `rollgate.audit_log` service.

## Roadmap

- Admin UI to view, toggle and roll out flags, with the audit trail
- Laravel Pennant driver
- Optional short-lived local cache for very hot paths
- Architecture overview and OpenFeature conformance tests

## Contributing

```bash
composer install
vendor/bin/phpunit                      # Redis tests are skipped without REDIS_URL
REDIS_URL=redis://127.0.0.1:6379 vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## License

MIT. See [LICENSE](LICENSE).
