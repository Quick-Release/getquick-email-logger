<?php

/**
 * Plugin Name: GQ Email
 * Plugin URI: https://getquick.io
 * Description: Logs every email a GETQUICK Site sends (wp_mail and AWS SES), with resend, bounce suppression, blocked domains, Discord notifications and an administrator-only WPGraphQL field.
 * Version: 2.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.3
 * Author: GETQUICK
 * Author URI: https://getquick.io
 * License: Proprietary
 * Text Domain: gq-email
 * Domain Path: /languages
 *
 * @package GetQuick\Email
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

// A second copy of this file (a stale autoloader during a folder swap) is a no-op.
if (defined('GQ_EMAIL_VERSION')) {
    return;
}

define('GQ_EMAIL_VERSION', '2.0.0');
define('GQ_EMAIL_FILE', __FILE__);

// Bedrock/Composer installs load the Site's autoloader; a manual install ships its own.
if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

if (! class_exists(\GetQuick\Email\Plugin::class)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>'
            . esc_html__('GQ Email cannot load its classes. Install it with Composer, or run composer install in the plugin directory.', 'gq-email')
            . '</p></div>';
    });

    return;
}

register_activation_hook(__FILE__, [\GetQuick\Email\Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [\GetQuick\Email\Lifecycle\Lifecycle::class, 'deactivate']);
// Data is removed only on uninstall, by uninstall.php.

if (\GetQuick\Email\Lifecycle\LegacyGuard::legacyLoaded()) {
    \GetQuick\Email\Lifecycle\LegacyGuard::register();

    return;
}

require_once __DIR__ . '/src/deprecated.php';

\GetQuick\Email\Plugin::getInstance();
