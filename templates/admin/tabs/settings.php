<?php
/**
 * Settings tab.
 *
 * @var bool $devToolsEnabled Only true on local and development environments.
 */

declare(strict_types=1);

use GetQuick\Email\Admin\AdminManager;
use GetQuick\Email\Config;

if (! defined('ABSPATH')) {
    exit;
}
?>
<p><?php esc_html_e('Configure Discord notifications for captured email logs.', 'gq-email'); ?></p>
<form action="options.php" method="post">
    <?php
    settings_fields(AdminManager::SETTINGS_GROUP_DISCORD);
    do_settings_sections(Config::ADMIN_PAGE);
    submit_button(__('Save settings', 'gq-email'));
    ?>
</form>

<hr>

<h2><?php esc_html_e('Maintenance', 'gq-email'); ?></h2>

<div style="display: flex; gap: 10px;">
    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" onsubmit="return confirm(<?php echo esc_attr((string) wp_json_encode(__('Delete ALL email logs? This cannot be undone.', 'gq-email'))); ?>);">
        <input type="hidden" name="action" value="<?php echo esc_attr(AdminManager::ACTION_RESET_LOGS); ?>">
        <?php wp_nonce_field(AdminManager::ACTION_RESET_LOGS); ?>
        <?php submit_button(__('Delete all logs', 'gq-email'), 'delete', 'submit', false); ?>
    </form>

    <?php if ($devToolsEnabled) : ?>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="<?php echo esc_attr(AdminManager::ACTION_SEED_LOGS); ?>">
            <?php wp_nonce_field(AdminManager::ACTION_SEED_LOGS); ?>
            <?php submit_button(__('Add 50 dummy logs', 'gq-email'), 'secondary', 'submit', false); ?>
        </form>
    <?php endif; ?>
</div>
