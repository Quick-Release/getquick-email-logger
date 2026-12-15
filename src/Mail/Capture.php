<?php

declare(strict_types=1);

namespace GetQuick\Email\Mail;

use GetQuick\Email\Config;
use GetQuick\Email\Database\BounceRepository;
use GetQuick\Email\Hooks;
use GetQuick\Email\Telemetry\Metrics;
use GetQuick\Email\Utils\Normalizer;
use WP_Error;

class Capture
{
    /**
     * The arguments of the wp_mail() call in progress. Core's wp_mail_succeeded
     * and wp_mail_failed data lose the Cc, Bcc, From, Reply-To and Content-Type
     * headers it parsed, so they are read from here.
     *
     * @var array<string, mixed>|null
     */
    private ?array $current = null;

    public function __construct(private readonly BounceRepository $bounces)
    {
    }

    public function registerHooks(): void
    {
        add_action('aws_ses_wp_mail_ses_sent_message', [$this, 'captureSesSent'], 20, 3);
        add_action('aws_ses_wp_mail_ses_error_sending_message', [$this, 'captureSesFailed'], 20, 3);

        add_filter('wp_mail', [$this, 'rememberMail'], PHP_INT_MAX, 1);
        add_action('wp_mail_succeeded', [$this, 'captureNonSesSent'], 20, 1);
        add_action('wp_mail_failed', [$this, 'captureNonSesFailed'], 20, 2);
    }

    /**
     * @param array<string, mixed> $atts
     * @return array<string, mixed>
     */
    public function rememberMail(mixed $atts): mixed
    {
        $this->current = is_array($atts) ? $atts : null;

        return $atts;
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $messageArgs
     */
    public function captureSesSent(mixed $result, array $args, array $messageArgs): void
    {
        unset($args);

        $providerMessageId = '';
        if (is_object($result) && method_exists($result, 'get')) {
            $providerMessageId = (string) $result->get('MessageId');
        } elseif (is_array($result) && isset($result['MessageId'])) {
            $providerMessageId = (string) $result['MessageId'];
        }

        $this->record('sent', $messageArgs, [
            'provider' => 'ses',
            'provider_message_id' => $providerMessageId,
            'context' => ['hook' => 'aws_ses_wp_mail_ses_sent_message'],
        ]);
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $messageArgs
     */
    public function captureSesFailed(mixed $exception, array $args, array $messageArgs): void
    {
        unset($args);

        $errorMessage = 'Unknown SES error';
        $errorCode = 'ses_error';
        if (is_object($exception) && method_exists($exception, 'getMessage')) {
            $errorMessage = (string) $exception->getMessage();
            $errorCode = $exception::class;
        }

        $this->record('failed', $messageArgs, [
            'provider' => 'ses',
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'context' => ['hook' => 'aws_ses_wp_mail_ses_error_sending_message'],
        ]);

        // Suppress future sends when SES reports a hard bounce or blocklisted address.
        if (stripos($errorMessage, 'Address is blacklisted') !== false || stripos($errorMessage, 'Hard bounce') !== false) {
            $bounced = 0;
            foreach (Normalizer::emailList($messageArgs['to'] ?? []) as $email) {
                if ($this->bounces->add($email, 'hard', $errorMessage)) {
                    $bounced++;
                }
            }

            Metrics::bounces('hard', $bounced);
        }
    }

    /**
     * @param array<string, mixed> $mailData
     */
    public function captureNonSesSent(array $mailData): void
    {
        if ($this->isSesMailerActive()) {
            return;
        }

        $this->record('sent', $this->withOriginalHeaders($mailData), [
            'provider' => 'wp_mail',
            'context' => ['hook' => 'wp_mail_succeeded'],
        ]);
    }

    /**
     * @param array<string, mixed> $mailData
     */
    public function captureNonSesFailed(WP_Error $error, array $mailData = []): void
    {
        if ($this->isSesMailerActive()) {
            return;
        }

        if ($mailData === []) {
            $errorData = $error->get_error_data();
            if (is_array($errorData)) {
                $mailData = $errorData;
            }
        }

        $this->record('failed', $this->withOriginalHeaders($mailData), [
            'provider' => 'wp_mail',
            'error_code' => (string) $error->get_error_code(),
            'error_message' => $error->get_error_message(),
            'context' => ['hook' => 'wp_mail_failed'],
        ]);
    }

    /**
     * @param array<string, mixed> $mailData
     * @return array<string, mixed>
     */
    private function withOriginalHeaders(array $mailData): array
    {
        $current = $this->current;
        $this->current = null;

        if ($current !== null && isset($current['headers'])) {
            $mailData['headers'] = $current['headers'];
        }

        return $mailData;
    }

    private function isSesMailerActive(): bool
    {
        return defined('AWS_SES_WP_MAIL_REGION') || defined('AWS_SES_WP_MAIL_USE_INSTANCE_PROFILE');
    }

    /**
     * @param array<string, mixed> $mailData
     * @param array<string, mixed> $overrides
     */
    private function record(string $status, array $mailData, array $overrides): void
    {
        Metrics::message($status, (string) $overrides['provider']);

        $event = $this->buildEvent($status, $mailData, $overrides);
        self::enqueueWrite($event);
    }

    /**
     * @param array<string, mixed> $mailData
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public function buildEvent(string $status, array $mailData, array $overrides = []): array
    {
        $headers = Normalizer::headers($mailData['headers'] ?? []);

        $to = Normalizer::emailList($mailData['to'] ?? []);
        $cc = Normalizer::emailList($headers['Cc'] ?? []);
        $bcc = Normalizer::emailList($headers['Bcc'] ?? []);
        $replyToList = Normalizer::emailList($headers['Reply-To'] ?? []);
        $contentType = (string) ($headers['Content-Type'] ?? 'text/plain');

        $bodyText = isset($mailData['text']) ? (string) $mailData['text'] : '';
        $bodyHtml = isset($mailData['html']) ? (string) $mailData['html'] : '';

        if ($bodyText === '' && $bodyHtml === '' && isset($mailData['message'])) {
            if (stripos($contentType, 'text/html') !== false) {
                $bodyHtml = (string) $mailData['message'];
            } else {
                $bodyText = (string) $mailData['message'];
            }
        }

        $event = [
            'created_at_utc' => gmdate('Y-m-d H:i:s'),
            'status' => $status,
            'provider' => (string) ($overrides['provider'] ?? 'ses'),
            'provider_message_id' => (string) ($overrides['provider_message_id'] ?? ''),
            'subject' => Normalizer::subject((string) ($mailData['subject'] ?? '')),
            'to' => $to,
            'from_email' => Normalizer::extractEmail((string) ($headers['From'] ?? '')),
            'reply_to' => $replyToList[0] ?? '',
            'cc' => $cc,
            'bcc' => $bcc,
            'headers' => $headers,
            'body_text' => $bodyText,
            'body_html' => $bodyHtml,
            'error_code' => sanitize_text_field((string) ($overrides['error_code'] ?? '')),
            'error_message' => sanitize_textarea_field((string) ($overrides['error_message'] ?? '')),
            'client_ref' => sanitize_text_field((string) ($overrides['client_ref'] ?? ($mailData['client_ref'] ?? ''))),
            'context' => is_array($overrides['context'] ?? null) ? $overrides['context'] : [],
        ];

        $filtered = Hooks::filter('event', [$event, $status, $mailData, $overrides]);

        return is_array($filtered) ? $filtered : $event;
    }

    /**
     * Writes through Action Scheduler when it is available, otherwise now.
     *
     * @param array<string, mixed> $event
     */
    public static function enqueueWrite(array $event): void
    {
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(Config::ASYNC_ACTION, [$event], Config::ASYNC_GROUP);

            return;
        }

        do_action(Config::ASYNC_ACTION, $event);
    }
}
