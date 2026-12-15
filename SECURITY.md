# Security

GQ Email runs only on GETQUICK-operated WordPress Sites. It stores personal
data on behalf of the Site's client (the Data controller): recipients,
subjects, bodies and headers of every email the Site sends.

## What it stores and who can read it

- Logs live in the Site's database (`{prefix}gq_email_logs`) for 90 days by
  default (`GQ_EMAIL_RETENTION_DAYS`), then a daily cron event deletes them.
  The suppression list (`{prefix}gq_email_bounces`) keeps addresses until
  they are removed.
- Only users with `manage_options` can open the log viewer, resend, send a
  test email, delete logs, change settings or query `sentEmailLogs` through
  WPGraphQL. Every admin action checks the capability and a nonce.
- Uninstalling the plugin deletes all of it on every site of a network.
  Deactivating keeps it.

## What leaves the Site

- **Discord**, only if enabled. Messages carry the Site host, status, time
  and, unless turned off, the subject and recipients. Turn off "Include
  recipients" and "Include subject" when the channel's audience shouldn't see
  them. The webhook URL is a credential: set it with
  `GQ_EMAIL_DISCORD_WEBHOOK_URL` from Sigillo rather than in wp-admin, and
  rotate it in Discord if it leaks.
- **Plugin telemetry** (gq-platform ADR 0016), only through gq-config when it
  is installed and collecting: daily counts of sent, failed and suppressed
  messages, suppressions by reason and hard bounces. Never an address,
  domain, subject, message ID or error text
  ([ADR 0002](docs/adr/0002-telemetry-counts-only.md)).
- Resend and the test form send mail through the Site's own `wp_mail()`.

## Hardening

- All template output is escaped and all SQL goes through `$wpdb->prepare()`
  (PHPCS enforces both in CI).
- Resend rebuilds headers from the stored log and strips line breaks from them.
- GraphQL cursors are validated before use.
- The dummy-log seeder exists only when `wp_get_environment_type()` is
  `local` or `development`.

## Reporting a problem

Report security issues privately to the Quick-Release maintainers, not in a
public issue. Don't include real email addresses, message content, webhook
URLs or other credentials in a report.
