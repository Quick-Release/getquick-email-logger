<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Integration;

use GetQuick\Email\GraphQL\Schema;
use GetQuick\Email\Plugin;
use RuntimeException;

/**
 * WPGraphQL is not installed in the suite: its registration functions are
 * recorded instead, and the resolver is called as WPGraphQL would call it.
 */
final class GraphQLTest extends TestCase
{
    /** @var array<string, array<string, mixed>> */
    public static array $fields = [];

    public static function wpSetUpBeforeClass(): void
    {
        if (! function_exists('register_graphql_object_type')) {
            require __DIR__ . '/fixtures/wpgraphql-stubs.php';
        }
    }

    private function resolve(array $args = []): array
    {
        self::$fields = [];
        (new Schema(Plugin::getInstance()->repository()))->registerTypes();

        return (self::$fields['RootQuery.sentEmailLogs']['resolve'])(null, $args);
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        wp_set_current_user(0);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not authorized to query sentEmailLogs.');
        $this->resolve();
    }

    public function testNonAdministratorsAreRefused(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        $this->expectException(RuntimeException::class);
        $this->resolve();
    }

    public function testAdministratorsPageThroughSentEmailsOnly(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $repository = Plugin::getInstance()->repository();
        for ($i = 1; $i <= 3; $i++) {
            $repository->insert($this->event(['subject' => "s{$i}", 'to' => ["r{$i}@example.com"], 'created_at_utc' => gmdate('Y-m-d H:i:s', time() - $i)]));
        }
        $repository->insert($this->event(['subject' => 'failed', 'status' => 'failed']));

        $page = $this->resolve(['first' => 2]);
        self::assertSame(['s1', 's2'], array_column($page['nodes'], 'subject'));
        self::assertSame(['r1@example.com'], $page['nodes'][0]['to']);
        self::assertTrue($page['pageInfo']['hasNextPage']);

        $next = $this->resolve(['first' => 2, 'after' => $page['pageInfo']['endCursor']]);
        self::assertSame(['s3'], array_column($next['nodes'], 'subject'));
        self::assertFalse($next['pageInfo']['hasNextPage']);
    }

    public function testFieldAndTypeNamesAreUnchangedFrom1x(): void
    {
        self::$fields = [];
        (new Schema(Plugin::getInstance()->repository()))->registerTypes();

        self::assertArrayHasKey('RootQuery.sentEmailLogs', self::$fields);
        self::assertSame('GetQuickSentEmailLogConnection', self::$fields['RootQuery.sentEmailLogs']['type']);
        self::assertArrayHasKey('GetQuickSentEmailLog', self::$fields);
    }
}
