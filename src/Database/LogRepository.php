<?php

declare(strict_types=1);

namespace GetQuick\Email\Database;

use GetQuick\Email\Hooks;

class LogRepository
{
    public function getTableName(): string
    {
        return TableNames::logs();
    }

    /**
     * @param array<string, mixed> $event
     */
    public function insert(array $event): bool
    {
        global $wpdb;

        $payloadFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        $toList = is_array($event['to'] ?? null) ? $event['to'] : [];
        $ccList = is_array($event['cc'] ?? null) ? $event['cc'] : [];
        $bccList = is_array($event['bcc'] ?? null) ? $event['bcc'] : [];
        $headers = is_array($event['headers'] ?? null) ? $event['headers'] : [];
        $context = is_array($event['context'] ?? null) ? $event['context'] : [];

        $data = [
            'created_at_utc' => (string) ($event['created_at_utc'] ?? gmdate('Y-m-d H:i:s')),
            'status' => (string) ($event['status'] ?? 'failed'),
            'provider' => (string) ($event['provider'] ?? 'ses'),
            'provider_message_id' => (string) ($event['provider_message_id'] ?? ''),
            'subject' => (string) ($event['subject'] ?? '(no subject)'),
            'to_count' => min(65535, count($toList)),
            'to_list_json' => (string) wp_json_encode(array_values($toList), $payloadFlags),
            'from_email' => (string) ($event['from_email'] ?? ''),
            'reply_to' => (string) ($event['reply_to'] ?? ''),
            'cc_list_json' => (string) wp_json_encode(array_values($ccList), $payloadFlags),
            'bcc_list_json' => (string) wp_json_encode(array_values($bccList), $payloadFlags),
            'headers_json' => (string) wp_json_encode($headers, $payloadFlags),
            'body_text' => (string) ($event['body_text'] ?? ''),
            'body_html' => (string) ($event['body_html'] ?? ''),
            'error_code' => (string) ($event['error_code'] ?? ''),
            'error_message' => (string) ($event['error_message'] ?? ''),
            'client_ref' => (string) ($event['client_ref'] ?? ''),
            'context_json' => (string) wp_json_encode($context, $payloadFlags),
        ];

        $formats = [
            '%s', '%s', '%s', '%s', '%s',
            '%d', '%s', '%s', '%s', '%s',
            '%s', '%s', '%s', '%s', '%s',
            '%s', '%s', '%s',
        ];

        $inserted = $wpdb->insert($this->getTableName(), $data, $formats);
        if ($inserted === false) {
            Hooks::action('insert_failed', [$wpdb->last_error, $event]);

            return false;
        }

        Hooks::action('inserted', [(int) $wpdb->insert_id, $event]);

        return true;
    }

    public function deleteBefore(string $cutoff, int $limit): int
    {
        global $wpdb;

        $deleted = $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM %i WHERE created_at_utc < %s ORDER BY created_at_utc ASC LIMIT %d',
                $this->getTableName(),
                $cutoff,
                max(1, $limit),
            )
        );

        return $deleted === false ? 0 : (int) $deleted;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetchById(int $id): ?array
    {
        global $wpdb;

        if ($id <= 0) {
            return null;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE id = %d', $this->getTableName(), $id),
            ARRAY_A
        );

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fetchLogs(int $page, int $perPage): array
    {
        global $wpdb;

        $perPage = max(1, $perPage);
        $offset = max(0, ($page - 1) * $perPage);

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, created_at_utc, status, subject, to_list_json, provider, provider_message_id, body_text, body_html
                FROM %i
                ORDER BY created_at_utc DESC, id DESC
                LIMIT %d OFFSET %d',
                $this->getTableName(),
                $perPage,
                $offset,
            ),
            ARRAY_A
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Sent rows at or after `$windowStart`, newest first, strictly after the cursor.
     *
     * @param array{created_at_utc: string, id: int}|null $cursor
     * @return array<int, array<string, mixed>>
     */
    public function fetchSent(string $windowStart, int $limit, ?array $cursor): array
    {
        global $wpdb;

        $table = $this->getTableName();
        $limit = max(1, $limit);

        if ($cursor === null) {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT id, created_at_utc, provider_message_id, subject, to_list_json
                FROM %i
                WHERE status = %s AND created_at_utc >= %s
                ORDER BY created_at_utc DESC, id DESC
                LIMIT %d',
                $table,
                'sent',
                $windowStart,
                $limit,
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT id, created_at_utc, provider_message_id, subject, to_list_json
                FROM %i
                WHERE status = %s AND created_at_utc >= %s
                    AND (created_at_utc < %s OR (created_at_utc = %s AND id < %d))
                ORDER BY created_at_utc DESC, id DESC
                LIMIT %d',
                $table,
                'sent',
                $windowStart,
                $cursor['created_at_utc'],
                $cursor['created_at_utc'],
                $cursor['id'],
                $limit,
            ), ARRAY_A);
        }

        return is_array($rows) ? $rows : [];
    }

    public function countLogs(): int
    {
        global $wpdb;

        $count = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $this->getTableName()));

        return is_numeric($count) ? (int) $count : 0;
    }

    public function truncate(): bool
    {
        global $wpdb;

        return $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $this->getTableName())) !== false;
    }
}
