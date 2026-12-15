<?php

declare(strict_types=1);

namespace GetQuick\Email\GraphQL;

use GetQuick\Email\Config;
use GetQuick\Email\Database\LogRepository;
use GetQuick\Email\Utils\Cursor;
use GraphQL\Error\UserError;
use RuntimeException;

/**
 * WPGraphQL `sentEmailLogs` for administrators.
 *
 * The field and type names are unchanged from getquick-email-logger 1.x so
 * existing consumers keep working after the rename.
 */
class Schema
{
    public const FIELD = 'sentEmailLogs';
    public const CAPABILITY = 'manage_options';

    public function __construct(private readonly LogRepository $repository)
    {
    }

    public function registerHooks(): void
    {
        if (Config::bool('GRAPHQL_ENABLED', true)) {
            add_action('graphql_register_types', [$this, 'registerTypes']);
        }
    }

    public function registerTypes(): void
    {
        if (! function_exists('register_graphql_object_type') || ! function_exists('register_graphql_field')) {
            return;
        }

        register_graphql_object_type('GetQuickSentEmailLog', [
            'description' => 'Single sent email log row from custom email logs table.',
            'fields' => [
                'id' => ['type' => 'ID'],
                'databaseId' => ['type' => 'Int'],
                'createdAtUtc' => ['type' => 'String'],
                'providerMessageId' => ['type' => 'String'],
                'subject' => ['type' => 'String'],
                'to' => ['type' => ['list_of' => 'String']],
                'cursor' => ['type' => 'String'],
            ],
        ]);

        register_graphql_object_type('GetQuickSentEmailLogPageInfo', [
            'description' => 'Pagination metadata for sent email logs query.',
            'fields' => [
                'hasNextPage' => ['type' => 'Boolean'],
                'endCursor' => ['type' => 'String'],
            ],
        ]);

        register_graphql_object_type('GetQuickSentEmailLogConnection', [
            'description' => 'Cursor-based connection for sent email logs.',
            'fields' => [
                'nodes' => ['type' => ['list_of' => 'GetQuickSentEmailLog']],
                'pageInfo' => ['type' => 'GetQuickSentEmailLogPageInfo'],
            ],
        ]);

        register_graphql_field('RootQuery', self::FIELD, [
            'description' => 'Sent emails in the configured window (30 days by default), newest first, with cursor pagination. Administrators only.',
            'type' => 'GetQuickSentEmailLogConnection',
            'args' => [
                'first' => [
                    'type' => 'Int',
                    'description' => 'Number of rows to fetch. The maximum is GQ_EMAIL_GRAPHQL_MAX_PAGE_SIZE (100 by default).',
                ],
                'after' => [
                    'type' => 'String',
                    'description' => 'Opaque cursor from the previous page endCursor.',
                ],
            ],
            'resolve' => function (mixed $root, array $args): array {
                unset($root);

                return $this->resolve($args);
            },
        ]);
    }

    /**
     * @param array<string, mixed> $args
     * @return array{nodes: array<int, array<string, mixed>>, pageInfo: array{hasNextPage: bool, endCursor: ?string}}
     */
    public function resolve(array $args): array
    {
        self::assertAccess();

        $maxPageSize = Config::int('GRAPHQL_MAX_PAGE_SIZE', 100, 1, 1000);
        $first = isset($args['first']) ? (int) $args['first'] : 50;
        $first = max(1, min($first, $maxPageSize));

        $windowDays = Config::int('SENT_WINDOW_DAYS', 30, 1, 3650);
        $windowStart = gmdate('Y-m-d H:i:s', time() - ($windowDays * DAY_IN_SECONDS));

        $cursor = null;
        if (isset($args['after']) && is_string($args['after']) && $args['after'] !== '') {
            $cursor = Cursor::decode($args['after']);
        }

        $rows = $this->repository->fetchSent($windowStart, $first + 1, $cursor);
        $hasNextPage = count($rows) > $first;
        if ($hasNextPage) {
            array_pop($rows);
        }

        $nodes = array_map(static function (array $row): array {
            $to = [];
            if (isset($row['to_list_json']) && is_string($row['to_list_json']) && $row['to_list_json'] !== '') {
                $decoded = json_decode($row['to_list_json'], true);
                if (is_array($decoded)) {
                    $to = array_values(array_filter(array_map('strval', $decoded)));
                }
            }

            $createdAt = (string) ($row['created_at_utc'] ?? '');
            $databaseId = (int) ($row['id'] ?? 0);

            return [
                'id' => (string) $databaseId,
                'databaseId' => $databaseId,
                'createdAtUtc' => $createdAt,
                'providerMessageId' => (string) ($row['provider_message_id'] ?? ''),
                'subject' => (string) ($row['subject'] ?? ''),
                'to' => $to,
                'cursor' => Cursor::encode($createdAt, $databaseId),
            ];
        }, $rows);

        $endCursor = $nodes === [] ? null : $nodes[count($nodes) - 1]['cursor'];

        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $hasNextPage,
                'endCursor' => $endCursor,
            ],
        ];
    }

    public static function assertAccess(): void
    {
        if (current_user_can(self::CAPABILITY)) {
            return;
        }

        if (class_exists(UserError::class)) {
            throw new UserError(esc_html__('Not authorized to query sentEmailLogs.', 'gq-email'));
        }

        throw new RuntimeException(esc_html__('Not authorized to query sentEmailLogs.', 'gq-email'));
    }
}
