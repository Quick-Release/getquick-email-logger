<?php

declare(strict_types=1);

namespace GetQuick\Email\Database;

use GetQuick\Email\Config;

/**
 * Moves the current site's getquick-email-logger 1.x data to GQ Email's names.
 *
 * Idempotent: every step checks what exists first, so it can run on every
 * upgrade, after a rollback to 1.x and forward again, or after a request that
 * died half way. See docs/adr/0001-rename-to-gq-email-and-migrate-data.md.
 */
class Migration
{
    private const MISSING = "\0gq-email-missing";

    /**
     * Option names that carry over unchanged, legacy => current.
     */
    private const OPTIONS = [
        Config::LEGACY_OPTION_DISCORD => Config::OPTION_DISCORD,
        Config::LEGACY_OPTION_BLOCKED_DOMAINS => Config::OPTION_BLOCKED_DOMAINS,
    ];

    /**
     * Whether this site still has anything under a 1.x name.
     */
    public function pending(): bool
    {
        if (get_option($this->legacySchemaOption(), self::MISSING) !== self::MISSING) {
            return true;
        }

        foreach (array_keys(self::OPTIONS) as $legacy) {
            if (get_option($legacy, self::MISSING) !== self::MISSING) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{logs: string, bounces: string}
     */
    public function run(): array
    {
        $report = [
            'logs' => $this->moveTable(TableNames::legacyLogs(), TableNames::logs(), false),
            'bounces' => $this->moveTable(TableNames::legacyBounces(), TableNames::bounces(), true),
        ];

        $this->moveOptions();
        $this->forgetLegacyState();

        return $report;
    }

    public function legacySchemaOption(): string
    {
        return Config::legacyName('SCHEMA_OPTION', Config::LEGACY_OPTION_SCHEMA_VERSION);
    }

    /**
     * @return string `none`, `same`, `renamed`, `merged` or `deferred`.
     */
    private function moveTable(string $from, string $to, bool $ignoreDuplicates): string
    {
        if ($from === $to) {
            return 'same';
        }

        $staging = TableNames::staging($from);
        $result = 'none';

        // Resume a merge an earlier request started.
        if ($this->exists($staging)) {
            if (! $this->exists($to)) {
                $this->rename($staging, $to);
                $result = 'renamed';
            } elseif (! $this->merge($staging, $to, $ignoreDuplicates)) {
                return 'deferred';
            } else {
                $result = 'merged';
            }
        }

        if (! $this->exists($from)) {
            return $result;
        }

        if (! $this->exists($to)) {
            $this->rename($from, $to);

            return 'renamed';
        }

        if ($this->isEmpty($to)) {
            $this->drop($to);
            $this->rename($from, $to);

            return 'renamed';
        }

        // Both hold rows (a rollback to 1.x, then forward again): append the 1.x rows.
        $this->rename($from, $staging);

        return $this->merge($staging, $to, $ignoreDuplicates) ? 'merged' : 'deferred';
    }

    /**
     * Copies `$staging` into `$to` and drops it. A marker option records the
     * copy so a request that dies before the drop never copies twice.
     */
    private function merge(string $staging, string $to, bool $ignoreDuplicates): bool
    {
        global $wpdb;

        $marker = Config::OPTION_MIGRATION_PREFIX . md5($staging);

        if (get_option($marker, '') !== 'copied') {
            $columns = array_values(array_diff(
                array_intersect($this->columns($staging), $this->columns($to)),
                ['id']
            ));

            if ($columns === []) {
                return false;
            }

            $list = implode(', ', array_fill(0, count($columns), '%i'));
            $verb = $ignoreDuplicates ? 'INSERT IGNORE INTO' : 'INSERT INTO';
            $copied = $wpdb->query(
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A fixed verb and one %i per column, built above.
                $wpdb->prepare("{$verb} %i ({$list}) SELECT {$list} FROM %i ORDER BY id ASC", $to, ...[...$columns, ...$columns, $staging])
            );

            if ($copied === false) {
                return false;
            }

            update_option($marker, 'copied', false);
        }

        $this->drop($staging);
        delete_option($marker);

        return true;
    }

    private function moveOptions(): void
    {
        foreach (self::OPTIONS as $legacy => $current) {
            $value = get_option($legacy, self::MISSING);
            if ($value === self::MISSING) {
                continue;
            }

            if (get_option($current, self::MISSING) === self::MISSING) {
                add_option($current, $value, '', false);
            }

            delete_option($legacy);
        }
    }

    private function forgetLegacyState(): void
    {
        delete_option($this->legacySchemaOption());

        $lock = Config::legacyName('SCHEMA_LOCK_KEY', Config::LEGACY_SCHEMA_LOCK);
        delete_transient($lock);
        if (is_multisite()) {
            delete_site_transient($lock);
        }

        wp_clear_scheduled_hook(Config::legacyName('CLEANUP_HOOK', Config::LEGACY_CRON_CLEANUP));
        // Queued 1.x Action Scheduler writes are kept: Plugin still handles the legacy hook.
    }

    public function exists(string $table): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    private function isEmpty(string $table): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i LIMIT 1', $table)) === null;
    }

    /**
     * @return array<int, string>
     */
    private function columns(string $table): array
    {
        global $wpdb;

        $columns = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table));

        return is_array($columns) ? array_map('strval', $columns) : [];
    }

    private function rename(string $from, string $to): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('RENAME TABLE %i TO %i', $from, $to));
    }

    private function drop(string $table): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
    }
}
