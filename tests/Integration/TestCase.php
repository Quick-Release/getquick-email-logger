<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Integration;

use GetQuick\Email\Config;
use GetQuick\Email\Database\TableNames;
use GetQuick\Email\Lifecycle\Lifecycle;
use GetQuick\Email\Plugin;
use WP_UnitTestCase;

/**
 * Real WordPress, real tables. The migration renames and drops tables, which
 * WordPress's per-test temporary tables and transaction can't contain, so each
 * test starts from, and leaves, an explicitly clean site.
 */
abstract class TestCase extends WP_UnitTestCase
{
    /** @var array<int, array{0: string, 1: array<string, string>, 2: int}> */
    protected array $telemetry = [];

    public function set_up(): void
    {
        parent::set_up();
        remove_filter('query', [$this, '_create_temporary_tables']);
        remove_filter('query', [$this, '_drop_temporary_tables']);

        Lifecycle::removeSiteData();
        Plugin::getInstance()->schema()->maybeInstall(true);

        $this->telemetry = [];
        add_action('gq_telemetry_count', function (string $metric, array $dimensions, int $value = 1): void {
            $this->telemetry[] = [$metric, $dimensions, $value];
        }, 10, 3);
    }

    public function tear_down(): void
    {
        Lifecycle::removeSiteData();
        parent::tear_down();
    }

    protected function tableExists(string $table): bool
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    protected function rowCount(string $table): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function rows(string $table): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id', $table), ARRAY_A);
    }

    protected function dropCurrentTables(): void
    {
        global $wpdb;

        foreach ([TableNames::logs(), TableNames::bounces()] as $table) {
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }
        delete_option(Config::OPTION_SCHEMA_VERSION);
    }

    /**
     * The tables and options getquick-email-logger 1.2.x created.
     */
    protected function createLegacyInstall(): void
    {
        global $wpdb;

        $logs = TableNames::legacyLogs();
        $bounces = TableNames::legacyBounces();
        $collate = $wpdb->get_charset_collate();

        $wpdb->query("CREATE TABLE {$logs} (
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
            KEY idx_created_at_utc (created_at_utc)
        ) {$collate}");

        $wpdb->query("CREATE TABLE {$bounces} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(191) NOT NULL,
            bounce_type VARCHAR(16) NOT NULL DEFAULT 'hard',
            reason TEXT NULL,
            created_at_utc DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uk_email (email)
        ) {$collate}");

        update_option(Config::LEGACY_OPTION_SCHEMA_VERSION, '1.2.0', false);
    }

    protected function insertLegacyLog(string $subject, string $status = 'sent', ?string $createdAt = null): void
    {
        global $wpdb;

        $wpdb->insert(TableNames::legacyLogs(), [
            'created_at_utc' => $createdAt ?? gmdate('Y-m-d H:i:s'),
            'status' => $status,
            'provider' => 'ses',
            'subject' => $subject,
            'to_count' => 1,
            'to_list_json' => '["legacy@example.com"]',
            'body_text' => 'legacy body',
        ]);
    }

    protected function insertLegacyBounce(string $email): void
    {
        global $wpdb;

        $wpdb->insert(TableNames::legacyBounces(), [
            'email' => $email,
            'bounce_type' => 'hard',
            'reason' => 'legacy',
            'created_at_utc' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function event(array $overrides = []): array
    {
        return array_merge([
            'created_at_utc' => gmdate('Y-m-d H:i:s'),
            'status' => 'sent',
            'provider' => 'wp_mail',
            'subject' => 'Hello',
            'to' => ['to@example.com'],
            'body_text' => 'Body',
        ], $overrides);
    }
}
