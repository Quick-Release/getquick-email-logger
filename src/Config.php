<?php

declare(strict_types=1);

namespace GetQuick\Email;

/**
 * Names and wp-config.php settings for GQ Email.
 *
 * Settings are read from `GQ_EMAIL_<NAME>` constants. Until 3.0.0 the
 * pre-rename `GETQUICK_EMAIL_LOGGER_<NAME>` constant is read when the new one
 * is not defined, with a deprecation notice under WP_DEBUG.
 *
 * The table name is the exception: `GETQUICK_EMAIL_LOGGER_TABLE_NAME` names the
 * legacy table the migration moves data from, never the table GQ Email writes
 * to (see docs/adr/0001-rename-to-gq-email-and-migrate-data.md).
 */
final class Config
{
    public const PREFIX = 'GQ_EMAIL_';
    public const LEGACY_PREFIX = 'GETQUICK_EMAIL_LOGGER_';

    public const TEXT_DOMAIN = 'gq-email';
    public const ADMIN_PAGE = 'gq-email';
    public const NOTICE_ARG = 'gq_email_notice';

    public const OPTION_DISCORD = 'gq_email_discord_settings';
    public const OPTION_BLOCKED_DOMAINS = 'gq_email_blocked_domains';
    public const OPTION_SCHEMA_VERSION = 'gq_email_schema_version';
    public const OPTION_SCHEMA_LOCK = 'gq_email_schema_lock';
    public const OPTION_MIGRATION_PREFIX = 'gq_email_migration_';

    public const CRON_CLEANUP = 'gq_email_cleanup';
    public const ASYNC_ACTION = 'gq_email_write_event';
    public const ASYNC_GROUP = 'gq-email';

    public const SCHEMA_VERSION = '2.0.0';

    public const DEFAULT_TABLE = 'gq_email_logs';

    /** Pre-rename identifiers, used only to migrate and to clean up. */
    public const LEGACY_PLUGIN_BASENAME = 'getquick-email-logger/getquick-email-logger.php';
    public const LEGACY_DEFAULT_TABLE = 'getquick_email_logs';
    public const LEGACY_OPTION_DISCORD = 'getquick_email_logger_discord_settings';
    public const LEGACY_OPTION_BLOCKED_DOMAINS = 'getquick_email_logger_blocked_domains';
    public const LEGACY_OPTION_SCHEMA_VERSION = 'getquick_email_logger_schema_version';
    public const LEGACY_SCHEMA_LOCK = 'getquick_email_logger_schema_lock';
    public const LEGACY_CRON_CLEANUP = 'getquick_email_logger_cleanup_event';
    public const LEGACY_ASYNC_ACTION = 'getquick_email_logger_write_event';
    public const LEGACY_ASYNC_GROUP = 'getquick-email-logger';

    /** @var array<string, true> */
    private static array $warned = [];

    public static function get(string $name, mixed $default = null): mixed
    {
        if (defined(self::PREFIX . $name)) {
            return constant(self::PREFIX . $name);
        }

        if (defined(self::LEGACY_PREFIX . $name)) {
            self::deprecated($name);

            return constant(self::LEGACY_PREFIX . $name);
        }

        return $default;
    }

    public static function isDefined(string $name): bool
    {
        return defined(self::PREFIX . $name) || defined(self::LEGACY_PREFIX . $name);
    }

    public static function bool(string $name, bool $default): bool
    {
        if (! self::isDefined($name)) {
            return $default;
        }

        return self::get($name) === true;
    }

    public static function int(string $name, int $default, int $min = 1, int $max = PHP_INT_MAX): int
    {
        $value = self::get($name, $default);
        $value = is_numeric($value) ? (int) $value : $default;

        return max($min, min($max, $value));
    }

    public static function string(string $name, string $default = ''): string
    {
        $value = self::get($name, $default);

        return is_string($value) ? $value : $default;
    }

    /**
     * Legacy override names for identifiers 1.x let wp-config.php rename.
     */
    public static function legacyName(string $name, string $default): string
    {
        $constant = self::LEGACY_PREFIX . $name;
        if (defined($constant) && is_string(constant($constant)) && constant($constant) !== '') {
            return (string) constant($constant);
        }

        return $default;
    }

    private static function deprecated(string $name): void
    {
        if (isset(self::$warned[$name]) || ! function_exists('wp_trigger_error')) {
            return;
        }

        self::$warned[$name] = true;
        wp_trigger_error(
            '',
            sprintf(
                'The %1$s constant is deprecated since GQ Email 2.0.0; define %2$s instead.',
                self::LEGACY_PREFIX . $name,
                self::PREFIX . $name
            ),
            E_USER_DEPRECATED
        );
    }
}
