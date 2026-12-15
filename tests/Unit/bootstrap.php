<?php

/**
 * Unit suite: the few WordPress functions the pure classes call, stubbed.
 * Anything touching the database or real hooks is in the integration suite.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

define('ABSPATH', '/tmp/gq-email-unit/');

// wp-config.php as a Site upgraded from 1.x might have it.
define('GETQUICK_EMAIL_LOGGER_RETENTION_DAYS', 14);
define('GETQUICK_EMAIL_LOGGER_SENT_WINDOW_DAYS', 7);
define('GQ_EMAIL_SENT_WINDOW_DAYS', 30);
define('GETQUICK_EMAIL_LOGGER_GRAPHQL_ENABLED', false);
define('GETQUICK_EMAIL_LOGGER_TABLE_NAME', 'custom_email_logs');

final class UnitHooks
{
    /** @var array<int, array{0: string, 1: array<int, mixed>}> */
    public static array $actions = [];

    /** @var array<int, string> */
    public static array $errors = [];

    /** @var array<string, callable> */
    public static array $throwing = [];

    public static function reset(): void
    {
        self::$actions = [];
        self::$errors = [];
        self::$throwing = [];
    }
}

$GLOBALS['wpdb'] = new class () {
    public string $prefix = 'wp_';
};

function do_action(string $hook, mixed ...$args): void
{
    if (isset(UnitHooks::$throwing[$hook])) {
        (UnitHooks::$throwing[$hook])();
    }

    UnitHooks::$actions[] = [$hook, $args];
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    return $value;
}

function wp_trigger_error(string $function, string $message, int $level = E_USER_NOTICE): void
{
    UnitHooks::$errors[] = $message;
}

function sanitize_text_field(string $value): string
{
    return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags($value)) ?? '');
}

function sanitize_textarea_field(string $value): string
{
    return trim(strip_tags($value));
}

function sanitize_email(string $value): string
{
    return preg_replace('/[^a-zA-Z0-9.!#$%&\'*+\/=?^_`{|}~@-]/', '', $value) ?? '';
}

function is_email(string $value): string|false
{
    return filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : false;
}

function esc_url_raw(string $url): string
{
    return filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#', $url) === 1 ? $url : '';
}
