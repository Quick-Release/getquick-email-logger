<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Integration;

use GetQuick\Email\Config;
use GetQuick\Email\Database\Migration;
use GetQuick\Email\Database\TableNames;
use GetQuick\Email\Plugin;

final class MigrationTest extends TestCase
{
    public function testUpgradeFrom1xRenamesTablesAndKeepsEveryRow(): void
    {
        $this->dropCurrentTables();
        $this->createLegacyInstall();
        $this->insertLegacyLog('first');
        $this->insertLegacyLog('second', 'failed');
        $this->insertLegacyBounce('bounced@example.com');
        $legacyRows = $this->rows(TableNames::legacyLogs());

        Plugin::getInstance()->schema()->maybeInstall();

        self::assertFalse($this->tableExists(TableNames::legacyLogs()));
        self::assertFalse($this->tableExists(TableNames::legacyBounces()));
        self::assertSame(
            array_map(static fn (array $row): array => [$row['id'], $row['subject'], $row['status']], $legacyRows),
            array_map(static fn (array $row): array => [$row['id'], $row['subject'], $row['status']], $this->rows(TableNames::logs()))
        );
        self::assertSame(1, $this->rowCount(TableNames::bounces()));
        self::assertSame(Config::SCHEMA_VERSION, get_option(Config::OPTION_SCHEMA_VERSION));
        self::assertFalse(get_option(Config::LEGACY_OPTION_SCHEMA_VERSION));
    }

    public function testUpgradeKeepsTheDbDeltaIndexesOfTheCurrentSchema(): void
    {
        global $wpdb;

        $this->dropCurrentTables();
        $this->createLegacyInstall();

        Plugin::getInstance()->schema()->maybeInstall();

        $indexes = $wpdb->get_col($wpdb->prepare('SHOW INDEX FROM %i', TableNames::logs()), 2);
        self::assertContains('idx_status_created_at', $indexes);
        self::assertContains('idx_client_ref_created_at', $indexes);
    }

    public function testEmptyCurrentTablesAreReplacedByTheLegacyOnes(): void
    {
        $this->createLegacyInstall();
        $this->insertLegacyLog('kept');

        self::assertSame(['logs' => 'renamed', 'bounces' => 'renamed'], (new Migration())->run());
        self::assertSame(['kept'], array_column($this->rows(TableNames::logs()), 'subject'));
    }

    public function testRollbackAndForwardAgainMergesBothHistories(): void
    {
        Plugin::getInstance()->repository()->insert($this->event(['subject' => 'after upgrade']));
        (new \GetQuick\Email\Database\BounceRepository())->add('both@example.com');

        // 1.x reinstalled for a while, then GQ Email again.
        $this->createLegacyInstall();
        $this->insertLegacyLog('during rollback');
        $this->insertLegacyBounce('both@example.com');
        $this->insertLegacyBounce('rollback@example.com');

        self::assertTrue((new Migration())->pending());
        self::assertSame(['logs' => 'merged', 'bounces' => 'merged'], (new Migration())->run());

        self::assertSame(['after upgrade', 'during rollback'], array_column($this->rows(TableNames::logs()), 'subject'));
        self::assertSame(['both@example.com', 'rollback@example.com'], array_column($this->rows(TableNames::bounces()), 'email'));
        foreach (array_merge([TableNames::legacyLogs(), TableNames::legacyBounces()], TableNames::legacyStaging()) as $table) {
            self::assertFalse($this->tableExists($table), $table);
        }
    }

    public function testRunningAgainChangesNothing(): void
    {
        $this->createLegacyInstall();
        $this->insertLegacyLog('once');

        (new Migration())->run();
        self::assertSame(['logs' => 'none', 'bounces' => 'none'], (new Migration())->run());
        self::assertSame(1, $this->rowCount(TableNames::logs()));
        self::assertFalse((new Migration())->pending());
    }

    public function testAMergeThatDiedAfterCopyingIsNotCopiedTwice(): void
    {
        global $wpdb;

        Plugin::getInstance()->repository()->insert($this->event(['subject' => 'current']));
        $this->createLegacyInstall();
        $this->insertLegacyLog('legacy');
        $staging = TableNames::staging(TableNames::legacyLogs());

        // State after the copy, before the drop.
        $wpdb->query($wpdb->prepare('RENAME TABLE %i TO %i', TableNames::legacyLogs(), $staging));
        $wpdb->query($wpdb->prepare('INSERT INTO %i (created_at_utc, status, provider, subject) SELECT created_at_utc, status, provider, subject FROM %i', TableNames::logs(), $staging));
        update_option(Config::OPTION_MIGRATION_PREFIX . md5($staging), 'copied', false);

        (new Migration())->run();

        self::assertSame(['current', 'legacy'], array_column($this->rows(TableNames::logs()), 'subject'));
        self::assertFalse($this->tableExists($staging));
        self::assertFalse(get_option(Config::OPTION_MIGRATION_PREFIX . md5($staging)));
    }

    public function testSettingsMoveToTheNewOptionNames(): void
    {
        $discord = ['enabled' => true, 'webhook_url' => 'https://discord.com/api/webhooks/1/x'];
        update_option(Config::LEGACY_OPTION_DISCORD, $discord);
        update_option(Config::LEGACY_OPTION_BLOCKED_DOMAINS, "spam.example\nmail.example");

        (new Migration())->run();

        self::assertSame($discord, get_option(Config::OPTION_DISCORD));
        self::assertSame("spam.example\nmail.example", get_option(Config::OPTION_BLOCKED_DOMAINS));
        self::assertFalse(get_option(Config::LEGACY_OPTION_DISCORD));
        self::assertFalse(get_option(Config::LEGACY_OPTION_BLOCKED_DOMAINS));
    }

    public function testSettingsSavedUnderTheNewNameAreNotOverwritten(): void
    {
        update_option(Config::OPTION_BLOCKED_DOMAINS, 'current.example');
        update_option(Config::LEGACY_OPTION_BLOCKED_DOMAINS, 'old.example');

        (new Migration())->run();

        self::assertSame('current.example', get_option(Config::OPTION_BLOCKED_DOMAINS));
        self::assertFalse(get_option(Config::LEGACY_OPTION_BLOCKED_DOMAINS));
    }

    public function testLegacyCronIsClearedAndTheNewOneScheduled(): void
    {
        wp_schedule_event(time() + 60, 'daily', Config::LEGACY_CRON_CLEANUP);
        $this->createLegacyInstall();

        Plugin::getInstance()->migrateLegacyData();
        Plugin::getInstance()->scheduleCleanup();

        self::assertFalse(wp_next_scheduled(Config::LEGACY_CRON_CLEANUP));
        self::assertIsInt(wp_next_scheduled(Config::CRON_CLEANUP));
    }

    public function testWritesQueuedBy1xStillLand(): void
    {
        do_action(Config::LEGACY_ASYNC_ACTION, $this->event(['subject' => 'queued by 1.x']));

        self::assertSame(['queued by 1.x'], array_column($this->rows(TableNames::logs()), 'subject'));
    }

    public function testAnotherRequestHoldingTheLockDefersTheMigration(): void
    {
        $this->dropCurrentTables();
        $this->createLegacyInstall();
        add_option(Config::OPTION_SCHEMA_LOCK, (string) (time() + 60), '', false);

        self::assertFalse(Plugin::getInstance()->schema()->maybeInstall());
        self::assertTrue($this->tableExists(TableNames::legacyLogs()));

        // A lock left by a request that died is taken over.
        update_option(Config::OPTION_SCHEMA_LOCK, (string) (time() - 1));
        self::assertTrue(Plugin::getInstance()->schema()->maybeInstall());
        self::assertFalse($this->tableExists(TableNames::legacyLogs()));
        self::assertFalse(get_option(Config::OPTION_SCHEMA_LOCK));
    }
}
