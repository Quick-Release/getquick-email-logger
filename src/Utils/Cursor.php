<?php

declare(strict_types=1);

namespace GetQuick\Email\Utils;

class Cursor
{
    public static function encode(string $createdAtUtc, int $id): string
    {
        return base64_encode($createdAtUtc . '|' . $id);
    }

    /**
     * @return array{created_at_utc: string, id: int}|null
     */
    public static function decode(string $cursor): ?array
    {
        $decoded = base64_decode($cursor, true);
        if (! is_string($decoded) || $decoded === '') {
            return null;
        }

        $parts = explode('|', $decoded);
        if (count($parts) !== 2) {
            return null;
        }

        if (! ctype_digit($parts[1]) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $parts[0]) !== 1) {
            return null;
        }

        return [
            'created_at_utc' => $parts[0],
            'id' => (int) $parts[1],
        ];
    }
}
