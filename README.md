# Rollgate

[![CI](https://github.com/faridhaghgooyan/rollgate/actions/workflows/ci.yml/badge.svg)](https://github.com/faridhaghgooyan/rollgate/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/php-8.2%20%E2%80%93%208.5-777bb4)](composer.json)
[![Symfony](https://img.shields.io/badge/symfony-6.4%20%7C%207%20%7C%208-black)](#symfony)
[![Packagist](https://img.shields.io/packagist/v/rollgate/rollgate)](https://packagist.org/packages/rollgate/rollgate)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

Self-hosted feature flags for PHP, stored in the Redis you already run. Sticky percentage rollouts, instant kill switches and an audit log, built on OpenFeature with Symfony support.

> **Status: v0.1, early.** The core, the OpenFeature provider and the Symfony bundle work and are tested. The admin UI and the Laravel Pennant driver are next. Expect breaking changes before 1.0.

## Why

[OpenFeature](https://openfeature.dev) gives PHP a standard API for feature flags, and Symfony is working on OpenFeature integration. Neither stores your flags. Hosted services do, but they mean a monthly bill and your flag data on someone else's servers.

Rollgate is the missing storage and management layer:

- **Your Redis, no new service.** Flags live in one Redis hash. Reading a flag is one `HGET`, memoised for the rest of the request.
- **Gradual rollouts that stick.** Serve a feature to 10% of users, then 25%, then everyone. Each user is hashed into a stable bucket, so they get the same answer on every request and every server, and raising the percentage only ever adds users.
- **Instant kill switches.** Turn a flag off and every server sees it on its next request. Callers get the default value they passed in.
- **Targeting rules.** Switch on by plan, country, email domain, app version or any attribute you pass.
- **Audit log.** Every change records who, when, why, and the flag before and after.
- **Standard flag format.** Flags use the [flagd](https://flagd.dev/reference/flag-definitions/) JSON schema, so you can keep them in git, import them, and move to or from flagd.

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

`fractional` hashes the flag key plus the targeting key with 32-bit MurmurHash3 and maps it onto the weights. Users with no targeting key fall through to the default variant. `FlagManager::rollout()` and `rollgate:rollout` write weights out of 10,000, so you can roll out in steps of 0.01%. They replace the flag's targeting with a single rollout rule; write the targeting yourself to combine a rollout with other rules, as in the example above.

Rollgate follows flagd's `fractional` semantics, but the exact bucket a user lands in is not guaranteed to match flagd's own SDKs.

### Storage

Each flag is stored as flagd JSON in the Redis hash `rollgate:flags`, keyed by flag key. The audit log is a capped list at `rollgate:audit`. Both use the configured prefix.

## Roadmap

- Admin UI to view, toggle and roll out flags, with the audit trail
- Laravel Pennant driver
- Optional short-lived local cache for very hot paths

## Contributing

```bash
composer install
vendor/bin/phpunit                      # Redis tests are skipped without REDIS_URL
REDIS_URL=redis://127.0.0.1:6379 vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## License

MIT. See [LICENSE](LICENSE).
