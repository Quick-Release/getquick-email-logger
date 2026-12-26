<?php

declare(strict_types=1);

require_once '/packages/autoload.php';
define('S3_UPLOADS_BUCKET', 'gq-test-media');
define('S3_UPLOADS_REGION', 'auto');
define('S3_UPLOADS_USE_INSTANCE_PROFILE', true);
add_filter('s3_uploads_s3_client_params', static function (array $params): array {
    $params['credentials'] = false;
    $params['endpoint'] = 'http://127.0.0.1:9000';
    $params['use_path_style_endpoint'] = true;

    return $params;
});
require_once '/packages/humanmade/s3-uploads/s3-uploads.php';

// Run queued writes explicitly after the web requests.
add_filter('action_scheduler_allow_async_request_runner', '__return_false');

add_action('template_redirect', static function (): void {
    $uploads = wp_get_upload_dir()['basedir'];
    if ($uploads !== 's3://gq-test-media/uploads') {
        wp_die('Unexpected uploads path ' . esc_html($uploads));
    }

    $case = $_GET['case'] ?? '';
    if ($case === 'control') {
        exit(file_put_contents("$uploads/control.txt", 'probe') === 5 ? 'uploaded' : 'error');
    }

    // Exercise wp_mail and its real success/failure hooks without delivering mail.
    add_action('phpmailer_init', static function ($mailer) use ($case): void {
        $mailer->isSendmail();
        $mailer->Sendmail = $case === 'sent' ? '/bin/true' : '/bin/false';
    });
    $mode = function_exists('as_enqueue_async_action') ? 'queued' : 'immediate';
    $sent = wp_mail('buyer@example.test', "$mode-$case", 'Test message');
    exit($mode . '-' . ($sent ? 'sent' : 'failed'));
});
