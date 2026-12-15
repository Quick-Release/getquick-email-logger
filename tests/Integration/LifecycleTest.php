<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Integration;

use GetQuick\Email\Config;
use GetQuick\Email\Database\TableNames;
use GetQuick\Email\Lifecycle\LegacyGuard;
use GetQuick\Email\Lifecycle\Lifecycle;
use GetQuick\Email\Plugin;

final class LifecycleTest extends TestCase
{
    public function testDeactivatingKeepsAllData(): void
    {
        Plugin::getInstance()->repository()->insert($this->event());
        update_option(Config::OPTION_DISCORD, ['enabled' => true]);
        Plugin::getInstance()->scheduleCleanup();

        Lifecycle::deactivate();

        self::assertSame(1, $this->rowCount(TableNames::logs()));
        self::assertTrue($this->tableExists(TableNames::bounces()));
        self::assertSame(['enabled' => true], get_option(Config::OPTION_DISCORD));
        self::assertFalse(wp_next_scheduled(Config::CRON_CLEANUP));
    }

    public function testUninstallRemovesCurrentAndLegacyData(): void
    {
        Plugin::getInstance()->repository()->insert($this->event());
        update_option(Config::OPTION_DISCORD, ['enabled' => true]);
        update_option(Config::OPTION_BLOCKED_DOMAINS, 'spam.example');
        update_option(Config::OPTION_MIGRATION_PREFIX . 'abc', 'copied');
        $this->createLegacyInstall();
        update_option(Config::LEGACY_OPTION_DISCORD, ['enabled' => true]);
        update_option(Config::LEGACY_OPTION_BLOCKED_DOMAINS, 'spam.example');
        Plugin::getInstance()->scheduleCleanup();
        wp_schedule_event(time() + 60, 'daily', Config::LEGACY_CRON_CLEANUP);

        $this->runUninstallFile();

        foreach ([TableNames::logs(), TableNames::bounces(), TableNames::legacyLogs(), TableNames::legacyBounces()] as $table) {
            self::assertFalse($this->tableExists($table), $table);
        }
        foreach ([
            Config::OPTION_DISCORD, Config::OPTION_BLOCKED_DOMAINS, Config::OPTION_SCHEMA_VERSION,
            Config::OPTION_MIGRATION_PREFIX . 'abc', Config::LEGACY_OPTION_DISCORD,
            Config::LEGACY_OPTION_BLOCKED_DOMAINS, Config::LEGACY_OPTION_SCHEMA_VERSION,
        ] as $option) {
            self::assertFalse(get_option($option), $option);
        }
        self::assertFalse(wp_next_scheduled(Config::CRON_CLEANUP));
        self::assertFalse(wp_next_scheduled(Config::LEGACY_CRON_CLEANUP));
    }

    /**
     * @group ms-required
     */
    public function testUninstallReachesEverySiteOfANetwork(): void
    {
        if (! is_multisite()) {
            self::markTestSkipped('Multisite only.');
        }

        $siteId = self::factory()->blog->create();
        switch_to_blog($siteId);
        Plugin::getInstance()->schema()->maybeInstall(true);
        Plugin::getInstance()->repository()->insert($this->event());
        $otherLogs = TableNames::logs();
        restore_current_blog();

        Lifecycle::uninstall();

        self::assertFalse($this->tableExists($otherLogs));
        self::assertFalse($this->tableExists(TableNames::logs()));
    }

    public function testDeactivatingThe1xPluginNoLongerWipesData(): void
    {
        $basename = Config::LEGACY_PLUGIN_BASENAME;
        $manual = 'deactivate_getquick-email-logger-main/getquick-email-logger.php';
        add_action('deactivate_' . $basename, LegacyGuard::LEGACY_DEACTIVATE_CALLBACK);
        add_action($manual, LegacyGuard::LEGACY_DEACTIVATE_CALLBACK);
        add_action($manual, '__return_null');

        LegacyGuard::disarmLegacyDeactivation();

        self::assertFalse(has_action('deactivate_' . $basename, LegacyGuard::LEGACY_DEACTIVATE_CALLBACK));
        self::assertFalse(has_action($manual, LegacyGuard::LEGACY_DEACTIVATE_CALLBACK));
        self::assertSame(10, has_action($manual, '__return_null'), 'other callbacks are untouched');
    }

    private function runUninstallFile(): void
    {
        if (! defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', 'gq-email/gq-email.php');
        }

        require dirname(__DIR__, 2) . '/uninstall.php';
    }
}
