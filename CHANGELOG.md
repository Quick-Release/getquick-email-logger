# Changelog

## 2.0.0 — Unreleased

Renamed from **getquick-email-logger** to **GQ Email**. Upgrading moves the
existing data in place; read the [migration guide](docs/migration.md) before
switching a Site. Proposed version: 2.0.0, because the package, namespace,
PHP minimum, licence and deactivation behaviour change.

### Changed

- Plugin `GQ Email`: slug and directory `gq-email`, main file `gq-email.php`,
  Composer package `getquick/gq-email` (replaces
  `getquick/getquick-email-logger`), namespace `GetQuick\Email`, text domain
  `gq-email`. Constants use `GQ_EMAIL_`; options, hooks, cron and admin actions
  use `gq_email_`. The settings screen moves to Settings → GQ Email; the old URL
  redirects.
- Requires PHP 8.3 and WordPress 6.4. Licence: proprietary.
- WPGraphQL `sentEmailLogs` and its `GetQuickSentEmailLog*` types are unchanged.

### Migration

- On activation, on the first request after the upgrade, and on admin
  requests while 1.x options remain, the 1.x tables are renamed to
  `{prefix}gq_email_logs` and `{prefix}gq_email_bounces` (merged when both
  exist), settings move to the `gq_email_*` options, and the 1.x cron event is
  cleared. Idempotent and locked; queued 1.x Action Scheduler writes still land.
- While 1.x is still active, GQ Email stays paused, shows a notice and disarms
  1.x's data-wiping deactivation.
- `GETQUICK_EMAIL_LOGGER_*` constants, the `getquick_email_logger_*` hooks,
  `getquick_email_logger_table_name()` and
  `getquick_email_logger_discord_sanitize_settings()` still work, as
  deprecated, until 3.0.0.

### Fixed

- Deactivating no longer deletes logs, the suppression list and settings. Only
  uninstalling does, now also on networks with more than 100 sites and for
  1.x leftovers.
- The "Add 50 dummy logs" seeder exists only on `local` and `development`
  environments.
- Log status badges and pagination are escaped; all templates escape output and
  are translatable.
- `wp_mail()` logs now record Cc, Bcc, Reply-To, From and HTML bodies (core's
  `wp_mail_succeeded`/`wp_mail_failed` data drops those headers).
- Resend strips line breaks from stored header values.
- The schema lock is atomic (an options-table lock with expiry).
- GraphQL cursors with a malformed date are rejected.

### Added

- Plugin telemetry through gq-config's `gq_telemetry_count` hook:
  `gq.email.messages`, `gq.email.suppressions` and `gq.email.bounces`, counts
  only ([ADR 0002](docs/adr/0002-telemetry-counts-only.md)).
- AGENTS.md, SECURITY.md, ADRs, the migration guide, PHPStan (level 6),
  PHPCS (WordPress security, SQL and i18n), php-cs-fixer, and PHPUnit unit
  and real-WordPress integration suites (single site and multisite).
- CI checks on PHP 8.3 to 8.5, and a release workflow that checks the tag
  against the plugin version before notifying the registry. The registry
  dispatch uses the organisation `REGISTRY_DISPATCH_TOKEN` like the other fleet
  plugins, replacing the personal `REGISTRY_TRIGGER_TOKEN` workflow.

## 1.2.1 and earlier

Released as getquick-email-logger. Tags `v1.2.2` and `v1.2.3` were pushed
with the plugin header still at `1.2.1`; the release workflow now refuses that.
