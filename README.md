# GQ Email

Private, proprietary WordPress plugin for GETQUICK Sites. It logs every email
a Site sends, through `wp_mail()` or the
[aws-ses-wp-mail](https://github.com/humanmade/aws-ses-wp-mail) plugin, in its
own tables, and adds:

- **Log viewer** under **Settings → GQ Email**, with resend for entries that
  store the message, and a test-email form.
- **Suppression.** A hard bounce or blocklisted address reported by SES goes on
  the suppression list. Mail to a listed address, or to a blocked domain
  (Settings → Blocked domains), is not sent and is logged as `suppressed`.
- **Discord notifications** of sent and failed mail through a webhook.
- **WPGraphQL** `sentEmailLogs`: sent mail of the last 30 days with cursor
  pagination, for users with `manage_options` only.
- **Retention.** A daily cron event deletes logs older than 90 days.
- **Plugin telemetry** counts through gq-config ([ADR 0002](docs/adr/0002-telemetry-counts-only.md)).

GQ Email was called **getquick-email-logger** up to 1.2.x. Upgrading moves
the existing data in place; see the [migration guide](docs/migration.md).

## Installation

Install `getquick/gq-email` from the private GETQUICK Composer registry; it
lands in `plugins/gq-email/`. Activate it with `wp plugin activate gq-email`.
A manual install must include the plugin's Composer autoloader
(`composer install --no-dev` in the plugin directory).

Requires PHP 8.3 and WordPress 6.4 or later. Action Scheduler is optional:
when present, writes are queued instead of happening during the request.

**Deactivating keeps all data.** Only deleting the plugin (uninstall) removes
its tables and settings, on every site of a network.

## Configuration

Optional constants in `wp-config.php`:

| Constant                                | Default         | Effect                                                             |
| --------------------------------------- | --------------- | ------------------------------------------------------------------ |
| `GQ_EMAIL_ENABLED`                      | `true`          | `false` turns off all capture and features.                        |
| `GQ_EMAIL_TABLE_NAME`                   | `gq_email_logs` | Log table name (the prefix is added; bounces use `_bounces`).      |
| `GQ_EMAIL_RETENTION_DAYS`               | `90`            | Days of logs to keep.                                              |
| `GQ_EMAIL_CLEANUP_BATCH_SIZE`           | `1000`          | Rows deleted per batch by the daily cleanup.                       |
| `GQ_EMAIL_CLEANUP_MAX_BATCHES`          | `3`             | Batches per daily cleanup run.                                     |
| `GQ_EMAIL_SENT_WINDOW_DAYS`             | `30`            | How far back `sentEmailLogs` reads.                                |
| `GQ_EMAIL_GRAPHQL_ENABLED`              | `true`          | `false` removes the WPGraphQL field.                               |
| `GQ_EMAIL_GRAPHQL_MAX_PAGE_SIZE`        | `100`           | Largest `first` for `sentEmailLogs`.                               |
| `GQ_EMAIL_DISCORD_ENABLED`              | setting         | Overrides the Discord settings screen; likewise `_WEBHOOK_URL`, `_USERNAME`, `_NOTIFY_SENT`, `_NOTIFY_FAILED`, `_INCLUDE_SUBJECT`, `_INCLUDE_RECIPIENTS`, `_TIMEOUT_SECONDS`. |

Each `GETQUICK_EMAIL_LOGGER_<NAME>` constant from 1.x still works when the
`GQ_EMAIL_<NAME>` one isn't defined, with a deprecation notice under
`WP_DEBUG`. `GETQUICK_EMAIL_LOGGER_TABLE_NAME` is the exception: it names the
1.x table to migrate from.

Prefer the constants for the Discord webhook URL: it is a credential, and a
constant keeps it out of the database.

## Hooks

| Hook                               | Type   | Arguments                                   |
| ---------------------------------- | ------ | ------------------------------------------- |
| `gq_email_event`                   | filter | `$event, $status, $mailData, $overrides`    |
| `gq_email_inserted`                | action | `$id, $event`                               |
| `gq_email_insert_failed`           | action | `$dbError, $event`                          |
| `gq_email_cleanup_completed`       | action | `$deleted, $cutoffUtc`                      |
| `gq_email_discord_message`         | filter | `$message, $event`                          |
| `gq_email_discord_delivery_failed` | action | `$response, $event, $payload`               |

The `getquick_email_logger_*` names still fire after these, as deprecated.

## Architecture

- `gq-email.php`: bootstrap; `uninstall.php`: data removal.
- `src/Config.php`, `src/Hooks.php`: names, settings and public hooks.
- `src/Database/`: repositories, schema and the 1.x migration.
- `src/Mail/`: capture, suppression and resend.
- `src/Lifecycle/`: activation, deactivation, uninstall and the 1.x guard.
- `src/Telemetry/`, `src/GraphQL/`, `src/Integrations/`, `src/Admin/`, `templates/`.

Development, checks and releases: [AGENTS.md](AGENTS.md).
Security: [SECURITY.md](SECURITY.md). Decisions: [docs/adr](docs/adr).
