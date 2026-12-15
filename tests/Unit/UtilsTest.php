<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Unit;

use GetQuick\Email\Integrations\DiscordService;
use GetQuick\Email\Mail\Suppression;
use GetQuick\Email\Utils\Cursor;
use GetQuick\Email\Utils\Normalizer;
use PHPUnit\Framework\TestCase;

final class UtilsTest extends TestCase
{
    public function testCursorRoundTrip(): void
    {
        $cursor = Cursor::encode('2026-12-01 10:00:00', 42);

        self::assertSame(['created_at_utc' => '2026-12-01 10:00:00', 'id' => 42], Cursor::decode($cursor));
    }

    public function testCursorRejectsTamperedInput(): void
    {
        self::assertNull(Cursor::decode('not base64!'));
        self::assertNull(Cursor::decode(base64_encode("x' OR 1=1 --|1")));
        self::assertNull(Cursor::decode(base64_encode('2026-12-01 10:00:00|1a')));
        self::assertNull(Cursor::decode(base64_encode('2026-12-01 10:00:00')));
    }

    public function testEmailListNormalizesAndDeduplicates(): void
    {
        self::assertSame(
            ['a@example.com', 'b@example.com'],
            Normalizer::emailList(['A <A@Example.com>, b@example.com', 'a@example.com', 'not-an-email'])
        );
    }

    public function testHeadersParseStringsAndArrays(): void
    {
        self::assertSame(
            ['From' => 'x@example.com', 'Content-Type' => 'text/html'],
            Normalizer::headers("from: x@example.com\r\ncontent-type: text/html\r\nbroken")
        );
        self::assertSame(['Cc' => 'c@example.com'], Normalizer::headers(['Cc' => ' c@example.com ']));
    }

    public function testSubjectIsBoundedAndNeverEmpty(): void
    {
        self::assertSame('(no subject)', Normalizer::subject('  '));
        self::assertSame(255, mb_strlen(Normalizer::subject(str_repeat('é', 300))));
    }

    public function testBlockedDomainsKeepOnlyValidDomains(): void
    {
        self::assertSame(
            "mail.ru\nexample.com",
            Suppression::sanitizeBlockedDomains("Mail.RU\r\n\nexample.com\nnot a domain\n<script>\nexample.com")
        );
        self::assertSame('', Suppression::sanitizeBlockedDomains(['x']));
    }

    public function testDiscordSettingsAreSanitized(): void
    {
        $settings = DiscordService::sanitizeSettings([
            'enabled' => '1',
            'webhook_url' => 'javascript:alert(1)',
            'username' => '<b>' . str_repeat('x', 100) . '</b>',
            'timeout_seconds' => '99',
        ]);

        self::assertTrue($settings['enabled']);
        self::assertSame('', $settings['webhook_url']);
        self::assertSame(80, mb_strlen((string) $settings['username']));
        self::assertSame(15, $settings['timeout_seconds']);
        self::assertFalse($settings['notify_sent']);
    }
}
