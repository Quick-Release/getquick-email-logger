<?php

declare(strict_types=1);

namespace GetQuick\Email\Database;

use GetQuick\Email\Config;

/**
 * Table names for the current site, current and pre-rename.
 */
final class TableNames
{
    public static function logs(): string
    {
        $configured = defined('GQ_EMAIL_TABLE_NAME') ? constant('GQ_EMAIL_TABLE_NAME') : Config::DEFAULT_TABLE;

        return self::prefixed(is_string($configured) ? $configured : '', Config::DEFAULT_TABLE);
    }

    public static function bounces(): string
    {
        $logs = self::logs();

        return str_ends_with($logs, '_logs') ? substr($logs, 0, -5) . '_bounces' : $logs . '_bounces';
    }

    /**
     * The 1.x log table, computed exactly as 1.x did.
     */
    public static function legacyLogs(): string
    {
        $configured = defined('GETQUICK_EMAIL_LOGGER_TABLE_NAME')
            ? constant('GETQUICK_EMAIL_LOGGER_TABLE_NAME')
            : Config::LEGACY_DEFAULT_TABLE;

        return self::prefixed(is_string($configured) ? $configured : '', Config::LEGACY_DEFAULT_TABLE);
    }

    /**
     * The 1.x bounce table: 1.x replaced every `_logs` in the log table name.
     */
    public static function legacyBounces(): string
    {
        return str_replace('_logs', '_bounces', self::legacyLogs());
    }

    /**
     * Staging names a merge moves legacy tables to before copying them.
     *
     * @return array<int, string>
     */
    public static function legacyStaging(): array
    {
        return [self::staging(self::legacyLogs()), self::staging(self::legacyBounces())];
    }

    public static function staging(string $table): string
    {
        return substr($table, 0, 55) . '_gqmerge';
    }

    private static function prefixed(string $name, string $fallback): string
    {
        global $wpdb;

        $name = (string) preg_replace('/[^a-zA-Z0-9_]/', '', $name);
        if ($name === '') {
            $name = $fallback;
        }

        $prefix = isset($wpdb->prefix) && is_string($wpdb->prefix) ? $wpdb->prefix : '';
        if ($prefix !== '' && ! str_starts_with($name, $prefix)) {
            $name = $prefix . ltrim($name, '_');
        }

        return $name;
    }
}
