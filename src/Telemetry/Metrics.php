<?php

declare(strict_types=1);

namespace GetQuick\Email\Telemetry;

/**
 * Plugin telemetry counts (gq-platform ADR 0016), reported through gq-config's
 * `gq_telemetry_count` action. Without gq-config the action does nothing.
 *
 * Only counts in closed dimension sets are reported: never an address, domain,
 * subject, message ID, error text or anything else from a message. A value
 * outside a closed set is not reported at all. gq-config aggregates the counts
 * into its daily snapshot and decides, per stage, whether to keep them.
 * See docs/adr/0002-telemetry-counts-only.md.
 */
final class Metrics
{
    public const ACTION = 'gq_telemetry_count';

    public const MESSAGES = 'gq.email.messages';
    public const SUPPRESSIONS = 'gq.email.suppressions';
    public const BOUNCES = 'gq.email.bounces';

    public const STATUSES = ['sent', 'failed', 'suppressed'];
    public const PROVIDERS = ['ses', 'wp_mail', 'local'];
    public const SUPPRESSION_REASONS = ['suppression_list', 'blocked_domain'];
    public const BOUNCE_TYPES = ['hard'];

    /** Internal suppression codes => catalogue reasons. */
    private const REASON_MAP = [
        'recipient_suppressed' => 'suppression_list',
        'domain_blocked' => 'blocked_domain',
    ];

    public static function message(string $status, string $provider): void
    {
        if (! in_array($status, self::STATUSES, true) || ! in_array($provider, self::PROVIDERS, true)) {
            return;
        }

        self::count(self::MESSAGES, ['status' => $status, 'provider' => $provider], 1);
    }

    public static function suppression(string $code): void
    {
        $reason = self::REASON_MAP[$code] ?? null;
        if ($reason === null) {
            return;
        }

        self::count(self::SUPPRESSIONS, ['reason' => $reason], 1);
    }

    public static function bounces(string $type, int $recipients): void
    {
        if ($recipients < 1 || ! in_array($type, self::BOUNCE_TYPES, true)) {
            return;
        }

        self::count(self::BOUNCES, ['type' => $type], $recipients);
    }

    /**
     * @param array<string, string> $dimensions
     */
    private static function count(string $metric, array $dimensions, int $value): void
    {
        // A report must never break sending mail.
        try {
            do_action(self::ACTION, $metric, $dimensions, $value);
        } catch (\Throwable) {
            return;
        }
    }
}
