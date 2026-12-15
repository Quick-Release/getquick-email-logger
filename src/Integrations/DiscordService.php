<?php

declare(strict_types=1);

namespace GetQuick\Email\Integrations;

use GetQuick\Email\Config;
use GetQuick\Email\Hooks;

class DiscordService
{
    public function registerHooks(): void
    {
        add_action(Hooks::PREFIX . 'inserted', [$this, 'handleLog'], 10, 2);
    }

    /**
     * @param array<string, mixed> $event
     */
    public function handleLog(int $insertId, array $event): void
    {
        unset($insertId);

        if (! $this->isEnabled()) {
            return;
        }

        $status = (string) ($event['status'] ?? 'failed');

        if ($status === 'sent' && ! $this->shouldNotifySent()) {
            return;
        }

        if ($status !== 'sent' && ! $this->shouldNotifyFailed()) {
            return;
        }

        $webhookUrl = $this->getWebhookUrl();
        if ($webhookUrl === '') {
            return;
        }

        $payload = [
            'content' => $this->buildMessage($event),
            'allowed_mentions' => ['parse' => []],
        ];

        $username = $this->getUsername();
        if ($username !== '') {
            $payload['username'] = $username;
        }

        $timeout = $this->getTimeout();

        $response = wp_remote_post($webhookUrl, [
            'timeout' => $timeout,
            'headers' => [
                'Content-Type' => 'application/json; charset=utf-8',
            ],
            'body' => wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);

        if (is_wp_error($response)) {
            Hooks::action('discord_delivery_failed', [$response, $event, $payload]);
            return;
        }

        $statusCode = wp_remote_retrieve_response_code($response);
        if ($statusCode < 200 || $statusCode >= 300) {
            Hooks::action('discord_delivery_failed', [$response, $event, $payload]);
        }
    }

    /**
     * @param array<string, mixed> $event
     */
    private function buildMessage(array $event): string
    {
        $status = (string) ($event['status'] ?? 'failed');
        $siteHost = wp_parse_url(home_url(), PHP_URL_HOST) ?? home_url();

        $lines = [
            sprintf('Site: %s', $siteHost),
            sprintf('Status: %s', strtoupper(sanitize_key($status))),
            sprintf('Time (UTC): %s', (string) ($event['created_at_utc'] ?? gmdate('Y-m-d H:i:s'))),
        ];

        if ($this->shouldIncludeSubject()) {
            $subject = wp_strip_all_tags((string) ($event['subject'] ?? '(no subject)'));
            $lines[] = sprintf('Subject: %s', $subject === '' ? '(no subject)' : $subject);
        }

        if ($this->shouldIncludeRecipients()) {
            $to = is_array($event['to'] ?? null) ? $event['to'] : [];
            $lines[] = sprintf('To: %s', $to === [] ? '(empty)' : implode(', ', $to));
        }

        $providerMessageId = trim((string) ($event['provider_message_id'] ?? ''));
        if ($providerMessageId !== '') {
            $lines[] = sprintf('Provider Message ID: %s', $providerMessageId);
        }

        if ($status !== 'sent') {
            $errorCode = wp_strip_all_tags((string) ($event['error_code'] ?? 'unknown'));
            $errorMessage = wp_strip_all_tags((string) ($event['error_message'] ?? 'unknown error'));
            $lines[] = sprintf('Error: [%s] %s', $errorCode, $errorMessage);
        }

        $message = implode("\n", $lines);
        $message = (string) Hooks::filter('discord_message', [$message, $event]);

        return $this->truncate($message, 1900);
    }

    private function truncate(string $message, int $maxLength): string
    {
        if (mb_strlen($message) <= $maxLength) {
            return $message;
        }

        return mb_substr($message, 0, $maxLength - 3) . '...';
    }

    /**
     * Sanitizes the Discord settings form.
     *
     * @return array<string, bool|int|string>
     */
    public static function sanitizeSettings(mixed $input): array
    {
        $source = is_array($input) ? $input : [];

        $settings = [
            'enabled' => ! empty($source['enabled']),
            'webhook_url' => esc_url_raw((string) ($source['webhook_url'] ?? '')),
            'username' => sanitize_text_field((string) ($source['username'] ?? '')),
            'notify_sent' => ! empty($source['notify_sent']),
            'notify_failed' => ! empty($source['notify_failed']),
            'include_subject' => ! empty($source['include_subject']),
            'include_recipients' => ! empty($source['include_recipients']),
            'timeout_seconds' => max(1, min(15, (int) ($source['timeout_seconds'] ?? 5))),
        ];

        $settings['username'] = mb_substr((string) $settings['username'], 0, 80);

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        $defaults = [
            'enabled' => false,
            'webhook_url' => '',
            'username' => '',
            'notify_sent' => true,
            'notify_failed' => true,
            'include_subject' => true,
            'include_recipients' => true,
            'timeout_seconds' => 5,
        ];

        $stored = get_option(Config::OPTION_DISCORD, []);
        $stored = is_array($stored) ? $stored : [];

        return wp_parse_args($stored, $defaults);
    }

    private function isEnabled(): bool
    {
        if (Config::isDefined('DISCORD_ENABLED')) {
            return Config::bool('DISCORD_ENABLED', false);
        }

        $settings = $this->getSettings();
        return (bool) ($settings['enabled'] ?? false);
    }

    private function getWebhookUrl(): string
    {
        $constant = Config::string('DISCORD_WEBHOOK_URL');
        if ($constant !== '') {
            return $constant;
        }

        $settings = $this->getSettings();
        return (string) ($settings['webhook_url'] ?? '');
    }

    private function getUsername(): string
    {
        $constant = trim(Config::string('DISCORD_USERNAME'));
        if ($constant !== '') {
            return $constant;
        }

        $settings = $this->getSettings();
        return (string) ($settings['username'] ?? '');
    }

    private function shouldNotifySent(): bool
    {
        if (Config::isDefined('DISCORD_NOTIFY_SENT')) {
            return Config::bool('DISCORD_NOTIFY_SENT', false);
        }

        $settings = $this->getSettings();
        return (bool) ($settings['notify_sent'] ?? true);
    }

    private function shouldNotifyFailed(): bool
    {
        if (Config::isDefined('DISCORD_NOTIFY_FAILED')) {
            return Config::bool('DISCORD_NOTIFY_FAILED', false);
        }

        $settings = $this->getSettings();
        return (bool) ($settings['notify_failed'] ?? true);
    }

    private function shouldIncludeSubject(): bool
    {
        if (Config::isDefined('DISCORD_INCLUDE_SUBJECT')) {
            return Config::bool('DISCORD_INCLUDE_SUBJECT', false);
        }

        $settings = $this->getSettings();
        return (bool) ($settings['include_subject'] ?? true);
    }

    private function shouldIncludeRecipients(): bool
    {
        if (Config::isDefined('DISCORD_INCLUDE_RECIPIENTS')) {
            return Config::bool('DISCORD_INCLUDE_RECIPIENTS', false);
        }

        $settings = $this->getSettings();
        return (bool) ($settings['include_recipients'] ?? true);
    }

    private function getTimeout(): int
    {
        if (Config::isDefined('DISCORD_TIMEOUT_SECONDS')) {
            return Config::int('DISCORD_TIMEOUT_SECONDS', 5, 1, 15);
        }

        $settings = $this->getSettings();
        return max(1, min(15, (int) ($settings['timeout_seconds'] ?? 5)));
    }
}
