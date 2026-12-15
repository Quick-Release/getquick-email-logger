<?php

declare(strict_types=1);

namespace GetQuick\Email\Database;

use GetQuick\Email\Config;

/**
 * Creates and upgrades the tables of the current site, after moving any 1.x data.
 */
class Schema
{
    private const LOCK_SECONDS = 60;

    public function __construct(private readonly Migration $migration = new Migration())
    {
    }

    public function isCurrent(): bool
    {
        return get_option(Config::OPTION_SCHEMA_VERSION, '') === Config::SCHEMA_VERSION;
    }

    /**
     * Runs the legacy migration and dbDelta when the schema is out of date, or
     * always when `$force` is true. Returns false if another request holds the lock.
     */
    public function maybeInstall(bool $force = false): bool
    {
        if (! $force && $this->isCurrent()) {
            return true;
        }

        if (! $this->lock()) {
            return false;
        }

        try {
            $this->migration->run();
            $this->install();
            update_option(Config::OPTION_SCHEMA_VERSION, Config::SCHEMA_VERSION, true);
        } finally {
            delete_option(Config::OPTION_SCHEMA_LOCK);
        }

        return true;
    }

    private function lock(): bool
    {
        $expires = (string) (time() + self::LOCK_SECONDS);
        if (add_option(Config::OPTION_SCHEMA_LOCK, $expires, '', false)) {
            return true;
        }

        $held = get_option(Config::OPTION_SCHEMA_LOCK, '0');
        if (is_numeric($held) && (int) $held >= time()) {
            return false;
        }

        // A request that died while holding the lock: take it over.
        delete_option(Config::OPTION_SCHEMA_LOCK);

        return add_option(Config::OPTION_SCHEMA_LOCK, $expires, '', false);
    }

    private function install(): void
    {
        global $wpdb;

        $tableLogs = TableNames::logs();
        $tableBounces = TableNames::bounces();
        $charsetCollate = $wpdb->get_charset_collate();

        $sqlLogs = "CREATE TABLE {$tableLogs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at_utc DATETIME NOT NULL,
            status VARCHAR(16) NOT NULL,
            provider VARCHAR(32) NOT NULL,
            provider_message_id VARCHAR(191) NULL,
            subject VARCHAR(255) NOT NULL,
            to_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            to_list_json LONGTEXT NULL,
            from_email VARCHAR(191) NULL,
            reply_to VARCHAR(191) NULL,
            cc_list_json LONGTEXT NULL,
            bcc_list_json LONGTEXT NULL,
            headers_json LONGTEXT NULL,
            body_text LONGTEXT NULL,
            body_html LONGTEXT NULL,
            error_code VARCHAR(100) NULL,
            error_message TEXT NULL,
            client_ref VARCHAR(100) NULL,
            context_json LONGTEXT NULL,
            PRIMARY KEY  (id),
            KEY idx_created_at_utc (created_at_utc),
            KEY idx_status_created_at (status, created_at_utc),
            KEY idx_provider_message_id (provider_message_id),
            KEY idx_client_ref_created_at (client_ref, created_at_utc)
        ) {$charsetCollate};";

        $sqlBounces = "CREATE TABLE {$tableBounces} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(191) NOT NULL,
            bounce_type VARCHAR(16) NOT NULL DEFAULT 'hard',
            reason TEXT NULL,
            created_at_utc DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uk_email (email),
            KEY idx_created_at (created_at_utc)
        ) {$charsetCollate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sqlLogs);
        dbDelta($sqlBounces);
    }
}
