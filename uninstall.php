<?php

/**
 * Deleting GQ Email removes its data from every site: logs, suppression list,
 * settings, schedules, and anything still under getquick-email-logger 1.x names.
 *
 * @package GetQuick\Email
 */

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

if (! class_exists(\GetQuick\Email\Lifecycle\Lifecycle::class)) {
    return;
}

\GetQuick\Email\Lifecycle\Lifecycle::uninstall();
