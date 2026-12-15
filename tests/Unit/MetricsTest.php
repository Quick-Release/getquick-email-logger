<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Unit;

use GetQuick\Email\Telemetry\Metrics;
use PHPUnit\Framework\TestCase;
use UnitHooks;

final class MetricsTest extends TestCase
{
    protected function setUp(): void
    {
        UnitHooks::reset();
    }

    public function testMessageCountUsesGqConfigsCollectorHook(): void
    {
        Metrics::message('sent', 'wp_mail');

        self::assertSame(
            [['gq_telemetry_count', ['gq.email.messages', ['status' => 'sent', 'provider' => 'wp_mail'], 1]]],
            UnitHooks::$actions
        );
    }

    public function testValuesOutsideTheClosedSetsAreNeverReported(): void
    {
        Metrics::message('sent', 'someone@example.com');
        Metrics::message('Order #123 confirmation', 'ses');
        Metrics::suppression('example.com');
        Metrics::bounces('soft', 2);
        Metrics::bounces('hard', 0);

        self::assertSame([], UnitHooks::$actions);
    }

    public function testSuppressionCodesMapToCatalogueReasons(): void
    {
        Metrics::suppression('recipient_suppressed');
        Metrics::suppression('domain_blocked');

        self::assertSame(['reason' => 'suppression_list'], UnitHooks::$actions[0][1][1]);
        self::assertSame(['reason' => 'blocked_domain'], UnitHooks::$actions[1][1][1]);
    }

    public function testBouncesCountRecipients(): void
    {
        Metrics::bounces('hard', 3);

        self::assertSame(['gq.email.bounces', ['type' => 'hard'], 3], UnitHooks::$actions[0][1]);
    }

    public function testEveryReportedValueIsInItsDeclaredSet(): void
    {
        foreach (Metrics::STATUSES as $status) {
            foreach (Metrics::PROVIDERS as $provider) {
                Metrics::message($status, $provider);
            }
        }

        self::assertCount(count(Metrics::STATUSES) * count(Metrics::PROVIDERS), UnitHooks::$actions);
        foreach (UnitHooks::$actions as [, $args]) {
            foreach ($args[1] as $value) {
                self::assertMatchesRegularExpression('/^[a-z_]+$/', $value);
            }
        }
    }

    public function testACollectorFailureNeverReachesTheMailPath(): void
    {
        UnitHooks::$throwing['gq_telemetry_count'] = static function (): void {
            throw new \RuntimeException('collector broke');
        };

        Metrics::message('failed', 'ses');

        $this->addToAssertionCount(1);
    }
}
