<?php

declare(strict_types=1);

namespace GetQuick\Email;

/**
 * Public hooks: `gq_email_<name>`, with the 1.x `getquick_email_logger_<name>`
 * still fired, as deprecated, until 3.0.0.
 */
final class Hooks
{
    public const PREFIX = 'gq_email_';
    public const LEGACY_PREFIX = 'getquick_email_logger_';
    public const SINCE = '2.0.0';

    /**
     * @param array<int, mixed> $args
     */
    public static function action(string $name, array $args): void
    {
        do_action(self::PREFIX . $name, ...$args);
        do_action_deprecated(self::LEGACY_PREFIX . $name, $args, self::SINCE, self::PREFIX . $name);
    }

    /**
     * @param array<int, mixed> $args The value first, then the context arguments.
     */
    public static function filter(string $name, array $args): mixed
    {
        $args[0] = apply_filters(self::PREFIX . $name, ...$args);

        return apply_filters_deprecated(self::LEGACY_PREFIX . $name, $args, self::SINCE, self::PREFIX . $name);
    }
}
