# ADR 0001: Rename to GQ Email and migrate Site data in place

- Status: Accepted, 2026-12-15, for release 2.0.0.
- Owner: this repository. Fleet ownership is recorded in gq-platform
  [ADR 0001](https://github.com/Quick-Release/gq-platform/blob/main/docs/adr/0001-ownership-of-work-across-getquick-repositories.md),
  which lists this plugin as Runtime under its old name.

## Context

The plugin shipped as `getquick-email-logger` (1.x): namespace
`GetQuick\EmailLogger`, main file `getquick-email-logger.php`, Composer
package `getquick/getquick-email-logger`, tables `{prefix}getquick_email_logs`
and `{prefix}getquick_email_bounces`, `getquick_email_logger_*` options, hooks
and cron events, and the Action Scheduler group `getquick-email-logger`. The
other fleet plugins use the `gq-` slug and `GetQuick\<Name>` namespace
(`gq-auth` and `GetQuick\Auth`, `gq-config` and `GetQuick\Config`).

Sites already hold months of logs, a suppression list, Discord settings and
blocked domains under the 1.x names. 1.x also deletes all of that when it is
**deactivated**, so the obvious way to swap plugins, deactivating the old one,
would destroy the data.

## Decision

1. **Names.** Plugin name `GQ Email`, slug and directory `gq-email`, main file
   `gq-email.php`, Composer package `getquick/gq-email` (which `replace`s
   `getquick/getquick-email-logger`, so the two can't be installed together),
   namespace `GetQuick\Email`, text domain `gq-email`. Constants use
   `GQ_EMAIL_`; options, hooks, cron events and admin actions use `gq_email_`.
   Tables are `{prefix}gq_email_logs` and `{prefix}gq_email_bounces`; the
   Action Scheduler group is `gq-email`.
2. **The repository keeps its name** until the owner renames it on GitHub.
   The registry builds the package from the repository's tags either way.
3. **Migration in place, per site, idempotent** (`Database\Migration`, run by
   `Database\Schema` under an options-table lock before `dbDelta`):
   - A 1.x table with no current table, or an empty one, is renamed with
     `RENAME TABLE`: no copy, every row and ID kept.
   - If both hold rows (a rollback to 1.x and forward again), the 1.x table is
     renamed to `<name>_gqmerge`, its rows are appended to the current table
     (bounces with `INSERT IGNORE`, since addresses are unique) and it is
     dropped. A marker option records the copy, so a request that dies before
     the drop never copies twice; the next run finishes the merge.
   - Settings move to the new option names unless the new option already
     exists. The 1.x schema option, lock and daily cron event are removed.
   - Queued 1.x Action Scheduler writes are **not** unscheduled: GQ Email also
     listens on `getquick_email_logger_write_event`, so they still land.
   - It runs on activation, on the first request after an upgrade, and on any
     admin request while 1.x options still exist.
4. **Safe swap.** While 1.x is still active, GQ Email does nothing except
   show a notice and remove 1.x's deactivation callback, so deactivating 1.x
   keeps its data. It never migrates under a running 1.x.
5. **Deactivation keeps data; only uninstall deletes it.** Uninstalling
   (deleting) GQ Email drops the current and 1.x tables and options on every
   site of a network.
6. **Compatibility until 3.0.0:**
   - `GETQUICK_EMAIL_LOGGER_<NAME>` constants are read when `GQ_EMAIL_<NAME>`
     isn't defined, with a deprecation notice. The exception is
     `GETQUICK_EMAIL_LOGGER_TABLE_NAME`, which names the 1.x table to migrate
     from. Data then moves to the `gq_email_*` tables, or to
     `GQ_EMAIL_TABLE_NAME` when it is defined.
   - The 1.x hooks (`getquick_email_logger_event`, `_inserted`, `_insert_failed`,
     `_cleanup_completed`, `_discord_message`, `_discord_delivery_failed`)
     still fire after their `gq_email_` equivalents, through
     `do_action_deprecated` and `apply_filters_deprecated`.
   - `getquick_email_logger_table_name()` and
     `getquick_email_logger_discord_sanitize_settings()` remain as deprecated
     wrappers. The other 1.x global functions were internal and are removed.
   - The WPGraphQL field `sentEmailLogs` and the `GetQuickSentEmailLog*`
     types keep their names, so Frontends need no change.
   - The old admin URL `options-general.php?page=getquick-email-logger`
     redirects to `?page=gq-email`.

## Considered options

- **Copy instead of rename.** A copy doubles the disk use of a large log
  table and needs a cut-over window; a rename is atomic and instant.
- **Keep the 1.x table names.** No data moves, but the old names would outlive
  the plugin, and a later deletion of the 1.x plugin through wp-admin would
  run its uninstall routine and drop them.
- **Rename the GraphQL field and types.** Frontends that query them would
  break for no gain; renaming them is a separate decision for a later major.

## Consequences

- Moving a Site is documented in [the migration guide](../migration.md). With
  Composer the swap is a package change; through wp-admin, activate GQ Email
  first and only then deactivate 1.x.
- Rolling back to 1.x needs the tables renamed back by hand (see the guide):
  1.x would otherwise start with empty tables. Going forward again merges.
- The release is 2.0.0: the namespace, package name, PHP minimum (8.3),
  licence and deactivation behaviour all change.
