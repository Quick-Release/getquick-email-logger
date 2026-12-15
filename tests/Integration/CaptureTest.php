<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Integration;

use GetQuick\Email\Config;
use GetQuick\Email\Database\BounceRepository;
use GetQuick\Email\Database\TableNames;
use WP_Error;

/**
 * Through real wp_mail() (the test suite's MockPHPMailer) and the hooks the
 * aws-ses-wp-mail plugin fires. Action Scheduler is absent, so writes are synchronous.
 */
final class CaptureTest extends TestCase
{
    public function set_up(): void
    {
        parent::set_up();
        reset_phpmailer_instance();
    }

    public function testSentWpMailIsLogged(): void
    {
        self::assertTrue(wp_mail(
            'Person <Person@Example.com>',
            'Order <b>42</b>',
            '<p>Hi</p>',
            ['Content-Type: text/html', 'Cc: cc@example.com', 'Reply-To: reply@example.com', 'From: Site <site@example.com>']
        ));

        $rows = $this->rows(TableNames::logs());
        self::assertCount(1, $rows);
        self::assertSame('sent', $rows[0]['status']);
        self::assertSame('wp_mail', $rows[0]['provider']);
        self::assertSame('Order 42', $rows[0]['subject']);
        self::assertSame('["person@example.com"]', $rows[0]['to_list_json']);
        self::assertSame('["cc@example.com"]', $rows[0]['cc_list_json']);
        self::assertSame('reply@example.com', $rows[0]['reply_to']);
        self::assertSame('site@example.com', $rows[0]['from_email']);
        self::assertSame('<p>Hi</p>', $rows[0]['body_html']);

        self::assertSame([['gq.email.messages', ['status' => 'sent', 'provider' => 'wp_mail'], 1]], $this->telemetry);
    }

    public function testFailedWpMailIsLogged(): void
    {
        do_action('wp_mail_failed', new WP_Error('wp_mail_failed', 'SMTP connect() failed.', [
            'to' => ['x@example.com'],
            'subject' => 'Broken',
            'message' => 'Body',
            'headers' => [],
        ]));

        $rows = $this->rows(TableNames::logs());
        self::assertSame('failed', $rows[0]['status']);
        self::assertSame('wp_mail_failed', $rows[0]['error_code']);
        self::assertSame('SMTP connect() failed.', $rows[0]['error_message']);
        self::assertSame([['gq.email.messages', ['status' => 'failed', 'provider' => 'wp_mail'], 1]], $this->telemetry);
    }

    public function testSesSentStoresTheProviderMessageId(): void
    {
        do_action('aws_ses_wp_mail_ses_sent_message', ['MessageId' => 'ses-123'], [], [
            'to' => 'ses@example.com',
            'subject' => 'Via SES',
            'message' => 'Body',
        ]);

        $rows = $this->rows(TableNames::logs());
        self::assertSame('ses', $rows[0]['provider']);
        self::assertSame('ses-123', $rows[0]['provider_message_id']);
        self::assertSame([['gq.email.messages', ['status' => 'sent', 'provider' => 'ses'], 1]], $this->telemetry);
    }

    public function testSesHardBounceSuppressesTheRecipients(): void
    {
        do_action('aws_ses_wp_mail_ses_error_sending_message', new \RuntimeException('Hard bounce for recipient'), [], [
            'to' => ['one@example.com', 'two@example.com'],
            'subject' => 'Bounced',
            'message' => 'Body',
        ]);

        $bounces = new BounceRepository();
        self::assertTrue($bounces->isSuppressed('one@example.com'));
        self::assertTrue($bounces->isSuppressed('two@example.com'));
        self::assertSame('RuntimeException', $this->rows(TableNames::logs())[0]['error_code']);
        self::assertSame([
            ['gq.email.messages', ['status' => 'failed', 'provider' => 'ses'], 1],
            ['gq.email.bounces', ['type' => 'hard'], 2],
        ], $this->telemetry);
    }

    public function testSuppressedRecipientIsNotSent(): void
    {
        (new BounceRepository())->add('gone@example.com');

        self::assertFalse(wp_mail('gone@example.com', 'Nope', 'Body'));
        self::assertSame('', tests_retrieve_phpmailer_instance()->get_sent()->to ?? '', 'nothing reached PHPMailer');

        $rows = $this->rows(TableNames::logs());
        self::assertCount(1, $rows);
        self::assertSame('suppressed', $rows[0]['status']);
        self::assertSame('recipient_suppressed', $rows[0]['error_code']);
        self::assertSame([
            ['gq.email.messages', ['status' => 'suppressed', 'provider' => 'local'], 1],
            ['gq.email.suppressions', ['reason' => 'suppression_list'], 1],
        ], $this->telemetry);
    }

    public function testBlockedDomainIsNotSent(): void
    {
        update_option(Config::OPTION_BLOCKED_DOMAINS, "spam.example\nother.example");

        self::assertFalse(wp_mail('Someone@SPAM.example', 'Nope', 'Body'));
        self::assertTrue(wp_mail('ok@example.com', 'Yes', 'Body'));

        self::assertSame(['suppressed', 'sent'], array_column($this->rows(TableNames::logs()), 'status'));
        self::assertContains(['gq.email.suppressions', ['reason' => 'blocked_domain'], 1], $this->telemetry);
    }

    public function testTelemetryCarriesNoPersonalData(): void
    {
        update_option(Config::OPTION_BLOCKED_DOMAINS, 'spam.example');
        wp_mail('person@example.com', 'Secret subject', 'Body');
        wp_mail('x@spam.example', 'Secret subject', 'Body');
        do_action('aws_ses_wp_mail_ses_error_sending_message', new \RuntimeException('Address is blacklisted'), [], ['to' => 'b@example.com', 'subject' => 'Secret subject']);

        self::assertNotSame([], $this->telemetry);
        foreach ($this->telemetry as [$metric, $dimensions, $value]) {
            self::assertContains($metric, ['gq.email.messages', 'gq.email.suppressions', 'gq.email.bounces']);
            self::assertIsInt($value);
            foreach ($dimensions as $key => $dimension) {
                self::assertMatchesRegularExpression('/^[a-z_]+$/', $key);
                self::assertMatchesRegularExpression('/^[a-z_]+$/', $dimension, 'only closed-set values');
            }
        }
    }

    public function testEventFilterRunsUnderBothNames(): void
    {
        add_filter('gq_email_event', static function (array $event): array {
            $event['client_ref'] = 'filtered';

            return $event;
        });
        add_filter('getquick_email_logger_event', static function (array $event): array {
            $event['subject'] = 'legacy filter';

            return $event;
        });
        $this->setExpectedDeprecated('getquick_email_logger_event');

        wp_mail('person@example.com', 'Original', 'Body');

        $row = $this->rows(TableNames::logs())[0];
        self::assertSame('filtered', $row['client_ref']);
        self::assertSame('legacy filter', $row['subject']);
    }
}
