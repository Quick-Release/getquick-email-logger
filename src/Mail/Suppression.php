<?php

declare(strict_types=1);

namespace GetQuick\Email\Mail;

use GetQuick\Email\Config;
use GetQuick\Email\Database\BounceRepository;
use GetQuick\Email\Telemetry\Metrics;
use GetQuick\Email\Utils\Normalizer;

class Suppression
{
    public function __construct(private readonly BounceRepository $bounceRepository)
    {
    }

    public function registerHooks(): void
    {
        // pre_wp_mail short-circuits wp_mail() when it returns anything but null.
        add_filter('pre_wp_mail', [$this, 'filterMailBeforeSend'], 10, 2);
    }

    /**
     * @param null|bool $return Returning anything but null short-circuits wp_mail().
     * @param array<string, mixed> $atts
     */
    public function filterMailBeforeSend(?bool $return, array $atts): ?bool
    {
        if ($return !== null) {
            return $return;
        }

        $headers = Normalizer::headers($atts['headers'] ?? []);
        $recipients = array_values(array_unique(array_merge(
            Normalizer::emailList($atts['to'] ?? []),
            Normalizer::emailList($headers['Cc'] ?? []),
            Normalizer::emailList($headers['Bcc'] ?? []),
        )));

        if ($recipients === []) {
            return null;
        }

        $blockedDomains = self::blockedDomains();

        $suppressed = [];
        $reason = 'recipient_suppressed';

        foreach ($recipients as $email) {
            if ($this->bounceRepository->isSuppressed($email)) {
                $suppressed[] = $email;
                continue;
            }

            $domain = strrchr($email, '@');
            $domain = is_string($domain) ? strtolower(ltrim($domain, '@')) : '';
            if ($domain !== '' && in_array($domain, $blockedDomains, true)) {
                $suppressed[] = $email;
                $reason = 'domain_blocked';
            }
        }

        if ($suppressed === []) {
            return null;
        }

        Metrics::message('suppressed', 'local');
        Metrics::suppression($reason);
        $this->logSuppression($atts, $suppressed, $reason);

        return false;
    }

    /**
     * @return array<int, string>
     */
    public static function blockedDomains(): array
    {
        $raw = get_option(Config::OPTION_BLOCKED_DOMAINS, '');
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (string $domain): string => strtolower(trim($domain)),
            explode("\n", $raw),
        ))));
    }

    /**
     * Sanitizes the blocked-domains setting: one valid domain per line.
     */
    public static function sanitizeBlockedDomains(mixed $input): string
    {
        if (! is_string($input)) {
            return '';
        }

        $domains = [];
        foreach (explode("\n", str_replace("\r\n", "\n", $input)) as $line) {
            $domain = strtolower(trim($line));
            if ($domain !== '' && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain) === 1) {
                $domains[] = $domain;
            }
        }

        return implode("\n", array_unique($domains));
    }

    /**
     * @param array<string, mixed> $atts
     * @param array<int, string> $suppressed
     */
    private function logSuppression(array $atts, array $suppressed, string $reason): void
    {
        $errorMessage = $reason === 'domain_blocked'
            ? 'Email was not sent because the recipient domain is blocked.'
            : 'Email was not sent because the recipient is in the suppression list.';

        // Written now, not queued: wp_mail() has already been short-circuited.
        do_action(Config::ASYNC_ACTION, [
            'created_at_utc' => gmdate('Y-m-d H:i:s'),
            'status' => 'suppressed',
            'provider' => 'local',
            'subject' => Normalizer::subject((string) ($atts['subject'] ?? '')),
            'to' => $suppressed,
            'error_code' => $reason,
            'error_message' => $errorMessage,
            'context' => ['suppressed_emails' => $suppressed],
        ]);
    }
}
