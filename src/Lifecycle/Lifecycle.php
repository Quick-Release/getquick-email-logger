<?php

declare(strict_types=1);

namespace GetQuick\Email\Lifecycle;

use GetQuick\Email\Config;
use GetQuick\Email\Database\Migration;
use GetQuick\Email\Database\TableNames;

/**
 * Activation, deactivation and uninstall.
 *
 * Deactivating keeps every log, setting and suppression; only uninstall
 * (deleting the plugin) removes data, under current and 1.x names alike.
 */
final class Lifecycle
{
    public static function deactivate(bool $networkWide = false): void
    {
        self::eachSite($networkWide, static function (): void {
            wp_clear_scheduled_hook(Config::CRON_CLEANUP);
            wp_clear_scheduled_hook(Config::legacyName('CLEANUP_HOOK', Config::LEGACY_CRON_CLEANUP));
        });
    }

    public static function uninstall(): void
    {
        self::eachSite(is_multisite(), [self::class, 'removeSiteData']);
    }

    /**
     * Removes every table, option, transient, cron event and queued action of the current site.
     */
    public static function removeSiteData(): void
    {
        global $wpdb;

        $tables = array_unique(array_merge(
            [TableNames::logs(), TableNames::bounces(), TableNames::legacyLogs(), TableNames::legacyBounces()],
            TableNames::legacyStaging(),
        ));

        foreach ($tables as $table) {
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }

        foreach ([
            Config::OPTION_DISCORD,
            Config::OPTION_BLOCKED_DOMAINS,
            Config::OPTION_SCHEMA_VERSION,
            Config::OPTION_SCHEMA_LOCK,
            Config::LEGACY_OPTION_DISCORD,
            Config::LEGACY_OPTION_BLOCKED_DOMAINS,
            (new Migration())->legacySchemaOption(),
        ] as $option) {
            delete_option($option);
        }

        $markers = $wpdb->get_col(
            $wpdb->prepare(
                'SELECT option_name FROM %i WHERE option_name LIKE %s',
                $wpdb->options,
                $wpdb->esc_like(Config::OPTION_MIGRATION_PREFIX) . '%'
            )
        );
        foreach ($markers as $marker) {
            delete_option((string) $marker);
        }

        $legacyLock = Config::legacyName('SCHEMA_LOCK_KEY', Config::LEGACY_SCHEMA_LOCK);
        delete_transient($legacyLock);
        if (is_multisite()) {
            delete_site_transient($legacyLock);
        }

        wp_clear_scheduled_hook(Config::CRON_CLEANUP);
        wp_clear_scheduled_hook(Config::legacyName('CLEANUP_HOOK', Config::LEGACY_CRON_CLEANUP));

        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(Config::ASYNC_ACTION, [], Config::ASYNC_GROUP);
            as_unschedule_all_actions(
                Config::legacyName('ASYNC_ACTION', Config::LEGACY_ASYNC_ACTION),
                [],
                Config::legacyName('ASYNC_GROUP', Config::LEGACY_ASYNC_GROUP)
            );
        }
    }

    /**
     * Runs `$callback` on the current site, or on every site of the network.
     */
    private static function eachSite(bool $networkWide, callable $callback): void
    {
        if (! is_multisite() || ! $networkWide) {
            $callback();

            return;
        }

        $siteIds = get_sites(['fields' => 'ids', 'number' => 0]);
        foreach ($siteIds as $siteId) {
            switch_to_blog((int) $siteId);
            try {
                $callback();
            } finally {
                restore_current_blog();
            }
        }
    }
}
