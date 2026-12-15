<?php
/**
 * Test email tab.
 *
 * @var string $defaultRecipient
 * @var string $defaultSubject
 * @var string $defaultMessage
 */

declare(strict_types=1);

use GetQuick\Email\Admin\AdminManager;

if (! defined('ABSPATH')) {
    exit;
}
?>
<p><?php esc_html_e('Send a test email through the current mail setup to check that delivery works.', 'gq-email'); ?></p>
<form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
    <input type="hidden" name="action" value="<?php echo esc_attr(AdminManager::ACTION_TEST_EMAIL); ?>">
    <?php wp_nonce_field(AdminManager::ACTION_TEST_EMAIL); ?>
    <table class="form-table" role="presentation">
        <tbody>
            <tr>
                <th scope="row"><label for="gq-email-test-to"><?php esc_html_e('Recipient email', 'gq-email'); ?></label></th>
                <td>
                    <input type="email" id="gq-email-test-to" name="to" class="regular-text" value="<?php echo esc_attr($defaultRecipient); ?>" required>
                    <p class="description"><?php esc_html_e('Use a mailbox you can read, so you can confirm delivery.', 'gq-email'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="gq-email-test-subject"><?php esc_html_e('Subject', 'gq-email'); ?></label></th>
                <td>
                    <input type="text" id="gq-email-test-subject" name="subject" class="regular-text" value="<?php echo esc_attr($defaultSubject); ?>">
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="gq-email-test-message"><?php esc_html_e('Message', 'gq-email'); ?></label></th>
                <td>
                    <textarea id="gq-email-test-message" name="message" rows="8" class="large-text code"><?php echo esc_textarea($defaultMessage); ?></textarea>
                    <p class="description"><?php esc_html_e('This uses wp_mail(), so it goes through the same transport and logging as the rest of the Site.', 'gq-email'); ?></p>
                </td>
            </tr>
        </tbody>
    </table>
    <?php submit_button(__('Send test email', 'gq-email')); ?>
</form>
