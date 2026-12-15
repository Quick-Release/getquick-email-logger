<?php
/**
 * Blocked domains tab.
 *
 * @var string $blockedDomains
 */

declare(strict_types=1);

use GetQuick\Email\Admin\AdminManager;
use GetQuick\Email\Config;

if (! defined('ABSPATH')) {
    exit;
}
?>
<div class="card" style="max-width: 800px; margin-top: 20px;">
    <h2><?php esc_html_e('Blocked domains', 'gq-email'); ?></h2>
    <p><?php esc_html_e('Enter one domain per line (for example, example.com). Email to these domains is not sent and is logged as suppressed.', 'gq-email'); ?></p>

    <form action="options.php" method="post">
        <?php settings_fields(AdminManager::SETTINGS_GROUP_BLOCKED_DOMAINS); ?>
        <textarea
            name="<?php echo esc_attr(Config::OPTION_BLOCKED_DOMAINS); ?>"
            rows="15"
            class="large-text code"
            placeholder="example.com&#10;spam-domain.net"
        ><?php echo esc_textarea($blockedDomains); ?></textarea>

        <p class="description"><?php esc_html_e('Only valid domain names are saved. Empty lines and duplicates are removed.', 'gq-email'); ?></p>

        <?php submit_button(__('Save blocked domains', 'gq-email')); ?>
    </form>
</div>
