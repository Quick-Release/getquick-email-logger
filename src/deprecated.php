<?php

/**
 * Global functions from getquick-email-logger 1.x, kept for callers outside
 * this plugin until 3.0.0. Each one reports itself as deprecated.
 *
 * @package GetQuick\Email
 */

declare(strict_types=1);

if (! function_exists('getquick_email_logger_table_name')) {
    /**
     * @deprecated 2.0.0 Use \GetQuick\Email\Database\TableNames::logs().
     */
    function getquick_email_logger_table_name(): string
    {
        _deprecated_function(__FUNCTION__, '2.0.0', '\GetQuick\Email\Database\TableNames::logs()');

        return \GetQuick\Email\Database\TableNames::logs();
    }
}

if (! function_exists('getquick_email_logger_discord_sanitize_settings')) {
    /**
     * @deprecated 2.0.0 Use \GetQuick\Email\Integrations\DiscordService::sanitizeSettings().
     *
     * @return array<string, bool|int|string>
     */
    function getquick_email_logger_discord_sanitize_settings(mixed $input): array
    {
        _deprecated_function(__FUNCTION__, '2.0.0', '\GetQuick\Email\Integrations\DiscordService::sanitizeSettings()');

        return \GetQuick\Email\Integrations\DiscordService::sanitizeSettings($input);
    }
}
