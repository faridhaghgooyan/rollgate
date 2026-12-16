# Changelog

## v0.1.1 (2026-12-17)

### Fixed
- `rollout()` and `rollgate:rollout` no longer overwrite a flag's other targeting rules. They change an existing `fractional` rule in place, or add the rollout after the existing rules.

### Changed
- When Redis is down, a request now waits for at most one timeout instead of one per flag read.
- The Symfony bundle's `dsn` connection now times out after 1 second instead of 30. Set `timeout` and `read_timeout` in the DSN to change this.
- The package description no longer mentions the admin UI or Laravel support, which are not released yet.

### Docs
- Quick start, a comparison with other approaches, Redis outage and long-running worker behaviour, and the audit log's retention, durability and limits.

## v0.1.0 (2026-12-16)

First release: Redis flag store, flagd flag format with JsonLogic targeting, sticky percentage rollouts, kill switch, audit log, OpenFeature provider and Symfony bundle with console commands.
