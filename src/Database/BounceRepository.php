<?php

declare(strict_types=1);

namespace GetQuick\Email\Database;

class BounceRepository
{
    public function getTableName(): string
    {
        return TableNames::bounces();
    }

    /**
     * Adds an address to the suppression list. True when it is on the list afterwards.
     */
    public function add(string $email, string $type = 'hard', string $reason = ''): bool
    {
        global $wpdb;

        $email = strtolower(trim($email));
        if (! is_email($email)) {
            return false;
        }

        if ($this->isSuppressed($email)) {
            return true;
        }

        return (bool) $wpdb->insert(
            $this->getTableName(),
            [
                'email' => $email,
                'bounce_type' => sanitize_key($type) !== '' ? sanitize_key($type) : 'hard',
                'reason' => sanitize_text_field($reason),
                'created_at_utc' => gmdate('Y-m-d H:i:s'),
            ],
            ['%s', '%s', '%s', '%s']
        );
    }

    public function isSuppressed(string $email): bool
    {
        global $wpdb;

        $email = strtolower(trim($email));
        if (! is_email($email)) {
            return false;
        }

        $id = $wpdb->get_var(
            $wpdb->prepare('SELECT id FROM %i WHERE email = %s', $this->getTableName(), $email)
        );

        return ! empty($id);
    }

    public function remove(string $email): bool
    {
        global $wpdb;

        return (bool) $wpdb->delete($this->getTableName(), ['email' => strtolower(trim($email))], ['%s']);
    }
}
