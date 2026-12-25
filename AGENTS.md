# GQ Email

GETQUICK **Runtime** WordPress plugin (formerly `getquick-email-logger`):
logs the mail a Site sends, suppression, resend, Discord notifications and an
admin-only WPGraphQL field. Private and proprietary; not distributed through
WordPress.org, so its directory guidelines don't apply.

## Ownership

- Fleet policy, repository ownership and the decision index live in
  [gq-platform](https://github.com/Quick-Release/gq-platform) (ADR 0001
  lists this repository as Runtime). Read the index before a change that
  crosses repositories. This repository's own decisions are in `docs/adr`.
- Edit only this repository. Changes for gq-platform, gq-site (install pins),
  gq-config, gq-telemetry or getquick-registry are hand-offs to their owners.
- Releases, tags, deploys and the GitHub repository rename need the owner's
  explicit approval.

## Rules

- Keep data until uninstall. Deactivation must never delete logs, the
  suppression list or settings.
- Every change to table, option, hook or cron names needs a migration and a
  test in `tests/Integration/MigrationTest.php`. Sites hold data under the
  1.x `getquick_email_logger_*` names until they upgrade; see
  `docs/adr/0001-rename-to-gq-email-and-migrate-data.md`.
- Escape all output in templates; check `manage_options` and a nonce on every
  admin action. `sentEmailLogs` stays administrator-only.
- Telemetry (gq-platform ADR 0016) goes only through `Telemetry\Metrics`:
  counts in closed dimension sets, never an address, domain, subject, message
  ID or error text. A new metric first needs a gq-telemetry catalogue change.
- No credentials in the repository, options examples, logs or test fixtures.
  The Discord webhook belongs in a `GQ_EMAIL_DISCORD_WEBHOOK_URL` constant
  read from Sigillo at deploy time.
- Keep the dummy-log seeder limited to `local` and `development`.

## Checks

PHP-only: Composer runs everything; there is no JavaScript toolchain
(gq-platform ADR 0004 doesn't require one for a PHP-only plugin).

```sh
composer install
composer check              # lint, version check, php-cs-fixer, PHPStan, PHPCS, unit tests
composer format             # apply php-cs-fixer
```

The integration suite runs real WordPress (wp-phpunit) against a disposable
database, which it wipes:

```sh
docker run -d --rm --name gq-email-test-db -e MARIADB_ROOT_PASSWORD=root \
  -e MARIADB_DATABASE=gq_email_tests -p 127.0.0.1:33061:3306 mariadb:11.4
composer test:integration                 # single site
WP_MULTISITE=1 composer test:integration  # network
docker stop gq-email-test-db
```

Point it elsewhere with `GQ_EMAIL_TEST_DB_HOST`, `_NAME`, `_USER` and
`_PASSWORD`. CI (`.github/workflows/checks.yml`) runs `composer check` on PHP
8.3, 8.4 and 8.5, and both integration modes on MariaDB.

Run `composer test:remote-uploads` after `composer install` with Docker Compose
available. CI runs it in the single-site job. It creates its own WordPress and
MariaDB containers with no published ports. The test checks sent and failed
mail over HTTP, first with immediate logging and then with standalone Action
Scheduler. A control writes through S3 Uploads to the local counting bucket.

## Releasing

1. Bump `Version:` and `GQ_EMAIL_VERSION` in `gq-email.php`, and move the
   CHANGELOG's Unreleased notes under `## X.Y.Z — date`.
   `composer version:check` must pass.
2. After merge, the owner pushes tag `vX.Y.Z` on `main`.
3. `.github/workflows/release.yml` checks that the tag is on the commit and
   matches all three versions, reruns the checks, then
   `dispatch-registry.yml` sends `plugin_updated` for `getquick/gq-email` to
   getquick-registry with the organisation secret `REGISTRY_DISPATCH_TOKEN`.
   A failed step dispatches nothing. The registry also rebuilds hourly.
