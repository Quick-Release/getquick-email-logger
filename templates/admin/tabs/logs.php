<?php
/**
 * Logs tab.
 *
 * @var array<int, array<string, mixed>> $logs
 * @var int                              $currentPage
 * @var int                              $totalPages
 * @var string                           $resendAction
 */

declare(strict_types=1);

use GetQuick\Email\Admin\AdminManager;

if (! defined('ABSPATH')) {
    exit;
}

$statusColors = [
    'sent' => '#1f7a1f',
    'failed' => '#b42318',
    'suppressed' => '#6b5300',
];
?>
<p><?php esc_html_e('Browse captured email logs and resend entries that store the message.', 'gq-email'); ?></p>

<?php if ($logs === []) : ?>
    <p><?php esc_html_e('No email logs yet.', 'gq-email'); ?></p>
<?php else : ?>
    <table class="widefat striped">
        <thead>
            <tr>
                <th scope="col"><?php esc_html_e('Date (UTC)', 'gq-email'); ?></th>
                <th scope="col"><?php esc_html_e('Status', 'gq-email'); ?></th>
                <th scope="col"><?php esc_html_e('Subject', 'gq-email'); ?></th>
                <th scope="col"><?php esc_html_e('Recipients', 'gq-email'); ?></th>
                <th scope="col"><?php esc_html_e('Provider', 'gq-email'); ?></th>
                <th scope="col"><?php esc_html_e('Message ID', 'gq-email'); ?></th>
                <th scope="col"><?php esc_html_e('Resend', 'gq-email'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($logs as $log) : ?>
                <?php
                $logId = (int) ($log['id'] ?? 0);
                $recipients = json_decode((string) ($log['to_list_json'] ?? '[]'), true);
                $recipients = is_array($recipients) ? array_map('strval', $recipients) : [];
                $status = (string) ($log['status'] ?? 'failed');
                $statusColor = $statusColors[$status] ?? $statusColors['failed'];
                $canResend = ! empty($log['body_text']) || ! empty($log['body_html']);
                ?>
                <tr>
                    <td><?php echo esc_html((string) ($log['created_at_utc'] ?? '')); ?></td>
                    <td>
                        <span style="display:inline-block;padding:2px 8px;border-radius:999px;background:<?php echo esc_attr($statusColor); ?>;color:#fff;font-size:11px;font-weight:600;"><?php echo esc_html(strtoupper($status)); ?></span>
                    </td>
                    <td><?php echo esc_html((string) ($log['subject'] ?? '(no subject)')); ?></td>
                    <td><?php echo esc_html($recipients === [] ? '(empty)' : implode(', ', $recipients)); ?></td>
                    <td><?php echo esc_html((string) ($log['provider'] ?? '')); ?></td>
                    <td><?php echo esc_html((string) ($log['provider_message_id'] ?? '')); ?></td>
                    <td>
                        <?php if ($canResend) : ?>
                            <?php
                            $resendUrl = wp_nonce_url(
                                add_query_arg(['action' => $resendAction, 'log_id' => $logId], admin_url('admin-post.php')),
                                $resendAction . '_' . $logId
                            );
                            ?>
                            <a href="<?php echo esc_url($resendUrl); ?>" class="button button-small" title="<?php esc_attr_e('Resend email', 'gq-email'); ?>">
                                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                                <span class="screen-reader-text"><?php esc_html_e('Resend email', 'gq-email'); ?></span>
                            </a>
                        <?php else : ?>
                            <span aria-hidden="true">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($totalPages > 1) : ?>
        <?php
        $pagination = paginate_links([
            'base' => AdminManager::pageUrl(['tab' => 'logs', 'paged' => '%#%']),
            'format' => '',
            'current' => $currentPage,
            'total' => $totalPages,
            'type' => 'list',
        ]);
        ?>
        <?php if (is_string($pagination)) : ?>
            <div class="tablenav"><div class="tablenav-pages"><?php echo wp_kses_post($pagination); ?></div></div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
