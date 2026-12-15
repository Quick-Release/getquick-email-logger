<?php

declare(strict_types=1);

namespace GetQuick\Email\Mail;

use GetQuick\Email\Config;
use GetQuick\Email\Database\LogRepository;

class Resender
{
    public const ACTION = 'gq_email_resend_email';

    public function __construct(private readonly LogRepository $repository)
    {
    }

    public function registerHooks(): void
    {
        if (is_admin()) {
            add_action('admin_post_' . self::ACTION, [$this, 'handleResendAction']);
        }
    }

    public function handleResendAction(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to do this.', 'gq-email'), 403);
        }

        $logId = isset($_GET['log_id']) ? absint(wp_unslash($_GET['log_id'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce action includes the ID and is checked next.
        check_admin_referer(self::ACTION . '_' . $logId);

        $redirectUrl = add_query_arg(
            [
                'page' => Config::ADMIN_PAGE,
                'tab' => 'logs',
            ],
            admin_url('options-general.php'),
        );

        $log = $this->repository->fetchById($logId);
        if ($log === null) {
            wp_safe_redirect(add_query_arg(Config::NOTICE_ARG, 'log_not_found', $redirectUrl));
            exit;
        }

        if (! $this->canResend($log)) {
            wp_safe_redirect(add_query_arg(Config::NOTICE_ARG, 'resend_unavailable', $redirectUrl));
            exit;
        }

        $mailArgs = $this->prepareMailArgs($log);
        $result = wp_mail($mailArgs['to'], $mailArgs['subject'], $mailArgs['message'], $mailArgs['headers']);

        wp_safe_redirect(add_query_arg(Config::NOTICE_ARG, $result ? 'resent' : 'resend_failed', $redirectUrl));
        exit;
    }

    /**
     * @param array<string, mixed> $log
     */
    public function canResend(array $log): bool
    {
        $recipients = $this->decodeEmailList((string) ($log['to_list_json'] ?? ''));

        if ($recipients === []) {
            return false;
        }

        return ((string) ($log['body_text'] ?? '') !== '') || ((string) ($log['body_html'] ?? '') !== '');
    }

    /**
     * @param array<string, mixed> $log
     * @return array{to: array<int, string>, subject: string, message: string, headers: array<int, string>}
     */
    private function prepareMailArgs(array $log): array
    {
        $to = $this->decodeEmailList((string) ($log['to_list_json'] ?? ''));
        $subject = (string) ($log['subject'] ?? '(no subject)');
        $message = (string) ($log['body_html'] ?? '');
        $headers = $this->decodeHeaders((string) ($log['headers_json'] ?? ''));

        if ($message === '') {
            $message = (string) ($log['body_text'] ?? '');
        }

        if ($headers === []) {
            $headers = $this->buildHeadersFromRow($log);
        }

        if ((string) ($log['body_html'] ?? '') !== '' && ! $this->headersContain($headers, 'Content-Type')) {
            $headers[] = 'Content-Type: text/html; charset=' . get_bloginfo('charset');
        }

        if ((string) ($log['body_html'] ?? '') === '' && ! $this->headersContain($headers, 'Content-Type')) {
            $headers[] = 'Content-Type: text/plain; charset=' . get_bloginfo('charset');
        }

        return [
            'to' => $to,
            'subject' => $subject,
            'message' => $message,
            'headers' => $headers,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function decodeEmailList(string $json): array
    {
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    /**
     * @return array<int, string>
     */
    private function decodeHeaders(string $json): array
    {
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }

        $headers = [];
        foreach ($decoded as $name => $value) {
            if (! is_string($name) || ! is_scalar($value)) {
                continue;
            }

            // Stored headers came from the captured message; drop any line breaks.
            $headers[] = $name . ': ' . str_replace(["\r", "\n"], '', (string) $value);
        }

        return $headers;
    }

    /**
     * @param array<string, mixed> $log
     * @return array<int, string>
     */
    private function buildHeadersFromRow(array $log): array
    {
        $headers = [];

        $fromEmail = trim((string) ($log['from_email'] ?? ''));
        if ($fromEmail !== '') {
            $headers[] = 'From: ' . $fromEmail;
        }

        $replyTo = trim((string) ($log['reply_to'] ?? ''));
        if ($replyTo !== '') {
            $headers[] = 'Reply-To: ' . $replyTo;
        }

        $cc = $this->decodeEmailList((string) ($log['cc_list_json'] ?? ''));
        if ($cc !== []) {
            $headers[] = 'Cc: ' . implode(', ', $cc);
        }

        $bcc = $this->decodeEmailList((string) ($log['bcc_list_json'] ?? ''));
        if ($bcc !== []) {
            $headers[] = 'Bcc: ' . implode(', ', $bcc);
        }

        return $headers;
    }

    /**
     * @param array<int, string> $headers
     */
    private function headersContain(array $headers, string $headerName): bool
    {
        $needle = strtolower($headerName . ':');

        foreach ($headers as $header) {
            if (str_starts_with(strtolower(trim((string) $header)), $needle)) {
                return true;
            }
        }

        return false;
    }
}
