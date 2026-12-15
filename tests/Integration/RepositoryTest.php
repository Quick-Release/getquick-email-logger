<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Integration;

use GetQuick\Email\Database\BounceRepository;
use GetQuick\Email\Database\LogRepository;
use GetQuick\Email\Database\TableNames;

final class RepositoryTest extends TestCase
{
    private LogRepository $logs;

    public function set_up(): void
    {
        parent::set_up();
        $this->logs = new LogRepository();
    }

    public function testInsertStoresTheEventAndFiresBothHookNames(): void
    {
        $inserted = [];
        add_action('gq_email_inserted', static function (int $id) use (&$inserted): void {
            $inserted[] = $id;
        });
        add_action('getquick_email_logger_inserted', '__return_null');
        $this->setExpectedDeprecated('getquick_email_logger_inserted');

        self::assertTrue($this->logs->insert($this->event([
            'to' => ['a@example.com', 'b@example.com'],
            'headers' => ['From' => 'site@example.com'],
            'context' => ['hook' => 'test'],
        ])));

        $row = $this->logs->fetchById($inserted[0]);
        self::assertNotNull($row);
        self::assertSame('Hello', $row['subject']);
        self::assertSame('2', (string) $row['to_count']);
        self::assertSame('["a@example.com","b@example.com"]', $row['to_list_json']);
        self::assertSame('{"From":"site@example.com"}', $row['headers_json']);
    }

    public function testFailedInsertFiresInsertFailed(): void
    {
        global $wpdb;

        $failures = 0;
        add_action('gq_email_insert_failed', static function () use (&$failures): void {
            $failures++;
        });
        $wpdb->query($wpdb->prepare('DROP TABLE %i', TableNames::logs()));

        $suppress = $wpdb->suppress_errors(true);
        self::assertFalse($this->logs->insert($this->event()));
        $wpdb->suppress_errors($suppress);
        self::assertSame(1, $failures);
    }

    public function testPagingCountingAndTruncate(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->logs->insert($this->event(['subject' => "m{$i}", 'created_at_utc' => gmdate('Y-m-d H:i:s', time() - (10 * $i))]));
        }

        self::assertSame(5, $this->logs->countLogs());
        self::assertSame(['m1', 'm2'], array_column($this->logs->fetchLogs(1, 2), 'subject'));
        self::assertSame(['m5'], array_column($this->logs->fetchLogs(3, 2), 'subject'));
        self::assertNull($this->logs->fetchById(0));

        self::assertTrue($this->logs->truncate());
        self::assertSame(0, $this->logs->countLogs());
    }

    public function testDeleteBeforeRemovesOnlyOldRowsInBatches(): void
    {
        $this->logs->insert($this->event(['subject' => 'old1', 'created_at_utc' => '2020-01-01 00:00:00']));
        $this->logs->insert($this->event(['subject' => 'old2', 'created_at_utc' => '2020-01-02 00:00:00']));
        $this->logs->insert($this->event(['subject' => 'new']));

        self::assertSame(1, $this->logs->deleteBefore('2021-01-01 00:00:00', 1));
        self::assertSame(['old2', 'new'], array_column($this->rows(TableNames::logs()), 'subject'));
        self::assertSame(1, $this->logs->deleteBefore('2021-01-01 00:00:00', 10));
        self::assertSame(['new'], array_column($this->rows(TableNames::logs()), 'subject'));
    }

    public function testFetchSentFollowsTheCursorAndSkipsOtherStatuses(): void
    {
        $now = time();
        $this->logs->insert($this->event(['subject' => 'a', 'created_at_utc' => gmdate('Y-m-d H:i:s', $now - 1)]));
        $this->logs->insert($this->event(['subject' => 'b', 'created_at_utc' => gmdate('Y-m-d H:i:s', $now - 1)]));
        $this->logs->insert($this->event(['subject' => 'failed', 'status' => 'failed']));
        $this->logs->insert($this->event(['subject' => 'c', 'created_at_utc' => gmdate('Y-m-d H:i:s', $now - 5)]));
        $this->logs->insert($this->event(['subject' => 'too old', 'created_at_utc' => '2020-01-01 00:00:00']));

        $window = gmdate('Y-m-d H:i:s', $now - 3600);
        $first = $this->logs->fetchSent($window, 2, null);
        self::assertSame(['b', 'a'], array_column($first, 'subject'));

        $last = end($first);
        $next = $this->logs->fetchSent($window, 2, ['created_at_utc' => $last['created_at_utc'], 'id' => (int) $last['id']]);
        self::assertSame(['c'], array_column($next, 'subject'));
    }

    public function testBounceListAddCheckRemove(): void
    {
        $bounces = new BounceRepository();

        self::assertFalse($bounces->add('not-an-email'));
        self::assertTrue($bounces->add(' Bounce@Example.com '));
        self::assertTrue($bounces->add('bounce@example.com'), 'already listed');
        self::assertSame(1, $this->rowCount(TableNames::bounces()));
        self::assertTrue($bounces->isSuppressed('BOUNCE@example.com'));

        self::assertTrue($bounces->remove('bounce@example.com'));
        self::assertFalse($bounces->isSuppressed('bounce@example.com'));
    }
}
