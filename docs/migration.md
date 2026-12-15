# Moving a Site from getquick-email-logger to GQ Email

GQ Email 2.0.0 is getquick-email-logger renamed (see
[ADR 0001](adr/0001-rename-to-gq-email-and-migrate-data.md)). Its logs,
suppression list, Discord settings and blocked domains move to the new names
on the first request after the switch. Nothing is copied off the server.

> **Never deactivate getquick-email-logger 1.x on its own.** 1.x deletes every
> log, bounce and setting when it is deactivated. GQ Email disarms that, but
> only while GQ Email is active. Removing the 1.x files (Composer) is safe:
> WordPress doesn't run a plugin's deactivation code when its files are gone.

## Before you start

- Take a database backup.
- Check `wp-config.php` for `GETQUICK_EMAIL_LOGGER_*` constants. They keep
  working (with a deprecation notice under `WP_DEBUG`); rename them to
  `GQ_EMAIL_*` when convenient. If `GETQUICK_EMAIL_LOGGER_TABLE_NAME` is set,
  leave it: the migration uses it to find the 1.x table.
- Code that calls `getquick_email_logger_*` hooks keeps working with a
  deprecation notice; move it to the `gq_email_*` hooks. GraphQL queries for
  `sentEmailLogs` need no change.
- The Site needs PHP 8.3 and WordPress 6.4 or later.

## Composer (Bedrock) Sites

1. Replace the package in one change, and let gq-site's pins follow:

   ```sh
   composer remove getquick/getquick-email-logger
   composer require getquick/gq-email:^2.0
   ```

   `getquick/gq-email` replaces the old package, so Composer refuses to
   install both.
2. Deploy. The old directory `getquick-email-logger/` disappears and
   WordPress deactivates it without running its code.
3. Activate GQ Email: `wp plugin activate gq-email` (add `--network` on a
   network). Activation migrates the current site; every other site of a
   network migrates on its next request.
4. Check: `wp option get gq_email_schema_version` prints `2.0.0`, and
   `wp db query "SHOW TABLES LIKE '%email%'"` shows `…gq_email_logs` and
   `…gq_email_bounces` and no `…getquick_email_*` table.

## Sites managed through wp-admin

1. Install GQ Email next to getquick-email-logger.
2. Activate **GQ Email first**. It stays paused and shows a notice while 1.x
   is active.
3. Deactivate getquick-email-logger. Its data is kept, and GQ Email starts and
   migrates it on the next page load.
4. Delete getquick-email-logger. Its uninstall routine only removes 1.x names,
   which no longer exist.

## Rolling back to 1.x

1.x doesn't know the new names, so rename the tables back before
reactivating it (replace `wp_` with the Site's prefix):

```sql
RENAME TABLE wp_gq_email_logs TO wp_getquick_email_logs,
             wp_gq_email_bounces TO wp_getquick_email_bounces;
```

Then remove `gq-email`, reinstall 1.x and re-enter the Discord settings and
blocked domains. If you skip the rename, 1.x starts with empty tables and GQ
Email merges both histories when you upgrade again.
