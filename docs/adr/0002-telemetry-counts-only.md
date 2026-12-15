# ADR 0002: Plugin telemetry is three counters, nothing from a message

- Status: Accepted, 2026-12-15, for release 2.0.0. The metrics only reach a
  snapshot once gq-telemetry's catalogue declares them (see Consequences).
- Owner: this repository emits. gq-config collects, gq-telemetry owns the
  catalogue and receiver, per gq-platform
  [ADR 0016](https://github.com/Quick-Release/gq-platform/blob/main/docs/adr/0016-plugin-telemetry-aggregated-personal-data-free-snapshots.md).

## Context

ADR 0016 has every GETQUICK plugin report through gq-config's
`gq_telemetry_count`, `gq_telemetry_timing` and `gq_telemetry_error` actions.
The collector aggregates the reports into one daily snapshot per Site and
sends it from cron. Without gq-config the actions do nothing. No personal
data: no addresses, content, URLs or free text, and every dimension is a
closed set.

Email is mostly personal data: recipients, subjects, bodies, message IDs,
error messages and recipient domains. What we want to know is how much mail
Sites send, how much fails, and how often suppression is used.

## Decision

`Telemetry\Metrics` reports three counters through `gq_telemetry_count`, one
per event, at the moment it happens (before any Action Scheduler write):

| Metric                  | Dimensions                                                             | Counted when                                                        |
| ----------------------- | ---------------------------------------------------------------------- | ------------------------------------------------------------------- |
| `gq.email.messages`     | `status`: `sent`, `failed`, `suppressed`; `provider`: `ses`, `wp_mail`, `local` | A message is sent, fails, or is stopped by suppression.             |
| `gq.email.suppressions` | `reason`: `suppression_list`, `blocked_domain`                         | A message is stopped before sending, by why.                        |
| `gq.email.bounces`      | `type`: `hard`                                                         | SES reports a hard bounce or a blocklisted address; value = recipients. |

- The values come from code, never from the message or from a filter, and any
  value outside these sets is not reported at all.
- No timing and no error metric. gq-config's error reporting only names
  gq-config's own shipped files, and a GQ Email error metric would need its
  own catalogue entry and source manifest; that's a later, separate change.
- A failing listener never breaks sending: reporting swallows its exceptions.
- Nothing else is changed. Stage scope (production currently sends the
  inventory only), the off switch and the legal hold on production sending
  stay entirely with gq-config and gq-platform.

## Considered options

- **Counting in a local table and reporting once a day.** That's what the
  collector already does; a second aggregate would duplicate it.
- **Per-domain or per-template counts.** Domains and subjects are free text
  and can identify people; ADR 0016 rules them out.

## Consequences

- Until gq-telemetry's catalogue declares these metrics and gq-config ships
  that catalogue, the collector drops the reports and counts them in
  `gq.telemetry.rejected` on staging. The catalogue change is a hand-off,
  drafted in the PR that adds this ADR.
- The inventory metric `gq.plugin.version` lists `getquick-email-logger` but
  not `gq-email`, so a Site running GQ Email drops out of the inventory until
  the slug is added.
