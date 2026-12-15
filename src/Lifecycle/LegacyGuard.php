<?php

declare(strict_types=1);

namespace GetQuick\Email\Lifecycle;

use GetQuick\Email\Config;

/**
 * While getquick-email-logger 1.x is still active next to GQ Email.
 *
 * 1.x drops every table and option when it is deactivated. GQ Email stays
 * idle (so mail is not logged twice) and unhooks that deactivation cleanup,
 * so deactivating 1.x keeps the data for GQ Email to migrate.
 */
final class LegacyGuard
{
    public const LEGACY_DEACTIVATE_CALLBACK = 'getquick_email_logger_on_deactivate';

    public static function legacyLoaded(): bool
    {
        return defined('GETQUICK_EMAIL_LOGGER_VERSION');
    }

    public static function register(): void
    {
        // plugins_loaded runs after every plugin registered its hooks, whatever the load order.
        add_action('plugins_loaded', [self::class, 'disarmLegacyDeactivation'], 0);
        add_action('admin_notices', [self::class, 'notice']);
        add_action('network_admin_notices', [self::class, 'notice']);
    }

    public static function disarmLegacyDeactivation(): void
    {
        global $wp_filter;

        // 1.x may sit in a directory other than getquick-email-logger/ (a manual install).
        $hooks = ['deactivate_' . Config::LEGACY_PLUGIN_BASENAME];
        foreach (array_keys(is_array($wp_filter) ? $wp_filter : []) as $hook) {
            if (is_string($hook) && str_starts_with($hook, 'deactivate_')) {
                $hooks[] = $hook;
            }
        }

        foreach (array_unique($hooks) as $hook) {
            remove_action($hook, self::LEGACY_DEACTIVATE_CALLBACK);
        }
    }

    public static function notice(): void
    {
        if (! current_user_can('activate_plugins')) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__(
                'GQ Email replaces getquick-email-logger and is paused while both are active. Deactivate getquick-email-logger: its logs and settings are kept and GQ Email moves them on the next page load.',
                'gq-email'
            )
        );
    }
}
