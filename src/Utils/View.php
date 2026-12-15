<?php

declare(strict_types=1);

namespace GetQuick\Email\Utils;

class View
{
    /**
     * Renders `templates/<template>.php`. Templates escape everything they print.
     *
     * @param array<string, mixed> $args Variables the template receives.
     */
    public static function render(string $template, array $args = []): void
    {
        if (preg_match('#^[a-z0-9-]+(/[a-z0-9-]+)*$#', $template) !== 1) {
            return;
        }

        $path = dirname(__DIR__, 2) . '/templates/' . $template . '.php';
        if (! is_file($path)) {
            if (function_exists('wp_trigger_error')) {
                wp_trigger_error(__METHOD__, sprintf('GQ Email template %s not found.', $template), E_USER_WARNING);
            }

            return;
        }

        (static function (string $__path, array $__args): void {
            extract($__args, EXTR_SKIP);
            require $__path;
        })($path, $args);
    }
}
