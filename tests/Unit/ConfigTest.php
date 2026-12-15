<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Unit;

use GetQuick\Email\Config;
use GetQuick\Email\Database\TableNames;
use PHPUnit\Framework\TestCase;
use UnitHooks;

final class ConfigTest extends TestCase
{
    protected function setUp(): void
    {
        UnitHooks::reset();
    }

    public function testLegacyConstantIsAFallbackWithADeprecationNotice(): void
    {
        self::assertSame(14, Config::int('RETENTION_DAYS', 90, 1, 3650));
        self::assertCount(1, UnitHooks::$errors);
        self::assertStringContainsString('GETQUICK_EMAIL_LOGGER_RETENTION_DAYS', UnitHooks::$errors[0]);
        self::assertStringContainsString('GQ_EMAIL_RETENTION_DAYS', UnitHooks::$errors[0]);
    }

    public function testNewConstantWinsOverLegacy(): void
    {
        self::assertSame(30, Config::int('SENT_WINDOW_DAYS', 1));
        self::assertSame([], UnitHooks::$errors);
    }

    public function testDefaultsWhenNothingIsDefined(): void
    {
        self::assertSame(1000, Config::int('CLEANUP_BATCH_SIZE', 1000));
        self::assertTrue(Config::bool('ENABLED', true));
        self::assertSame('', Config::string('DISCORD_WEBHOOK_URL'));
    }

    public function testBooleansAreStrictLike1x(): void
    {
        self::assertFalse(Config::bool('GRAPHQL_ENABLED', true));
    }

    public function testIntegersAreClamped(): void
    {
        self::assertSame(20, Config::int('RETENTION_DAYS', 90, 20, 100));
    }

    public function testCurrentTablesIgnoreTheLegacyTableConstant(): void
    {
        self::assertSame('wp_gq_email_logs', TableNames::logs());
        self::assertSame('wp_gq_email_bounces', TableNames::bounces());
    }

    public function testLegacyTablesFollowThe1xRules(): void
    {
        self::assertSame('wp_custom_email_logs', TableNames::legacyLogs());
        self::assertSame('wp_custom_email_bounces', TableNames::legacyBounces());
        self::assertSame(['wp_custom_email_logs_gqmerge', 'wp_custom_email_bounces_gqmerge'], TableNames::legacyStaging());
    }
}
