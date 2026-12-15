<?php

declare(strict_types=1);

namespace GetQuick\Email\Admin;

use GetQuick\Email\Config;
use GetQuick\Email\Database\LogRepository;
use GetQuick\Email\Integrations\DiscordService;
use GetQuick\Email\Mail\Resender;
use GetQuick\Email\Mail\Suppression;
use GetQuick\Email\Utils\View;

class AdminManager
{
    public const CAPABILITY = 'manage_options';

    public const ACTION_TEST_EMAIL = 'gq_email_send_test_email';
    public const ACTION_RESET_LOGS = 'gq_email_reset_logs';
    public const ACTION_SEED_LOGS = 'gq_email_seed_logs';

    public const SETTINGS_GROUP_DISCORD = 'gq_email_discord';
    public const SETTINGS_GROUP_BLOCKED_DOMAINS = 'gq_email_blocked_domains';

    private const LEGACY_PAGE = 'getquick-email-logger';
    private const PER_PAGE = 25;

    public function __construct(private readonly LogRepository $repository)
    {
    }

    /**
     * Dummy-log seeding exists only on local and development environments.
     */
    public static function devToolsEnabled(): bool
    {
        return in_array(wp_get_environment_type(), ['local', 'development'], true);
    }

    public function registerHooks(): void
    {
        if (! is_admin()) {
            return;
        }

        add_action('admin_menu', [$this, 'addMenuPages']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_init', [$this, 'redirectLegacyPage']);
        add_action('admin_post_' . self::ACTION_TEST_EMAIL, [$this, 'handleTestEmail']);
        add_action('admin_post_' . self::ACTION_RESET_LOGS, [$this, 'handleResetLogs']);

        if (self::devToolsEnabled()) {
            add_action('admin_post_' . self::ACTION_SEED_LOGS, [$this, 'handleSeedLogs']);
        }
    }

    public function addMenuPages(): void
    {
        add_options_page(
            __('GQ Email', 'gq-email'),
            __('GQ Email', 'gq-email'),
            self::CAPABILITY,
            Config::ADMIN_PAGE,
            [$this, 'renderAdminPage']
        );
    }

    /**
     * Sends bookmarks of the 1.x screen to the current one.
     */
    public function redirectLegacyPage(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect between two admin screens.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
        if ($page !== self::LEGACY_PAGE || ! current_user_can(self::CAPABILITY)) {
            return;
        }

        wp_safe_redirect(self::pageUrl());
        exit;
    }

    public function registerSettings(): void
    {
        register_setting(self::SETTINGS_GROUP_DISCORD, Config::OPTION_DISCORD, [
            'type' => 'object',
            'sanitize_callback' => [DiscordService::class, 'sanitizeSettings'],
            'default' => [],
        ]);

        register_setting(self::SETTINGS_GROUP_BLOCKED_DOMAINS, Config::OPTION_BLOCKED_DOMAINS, [
            'type' => 'string',
            'sanitize_callback' => [Suppression::class, 'sanitizeBlockedDomains'],
            'default' => '',
        ]);

        add_settings_section(
            'gq_email_discord_main',
            __('Discord notifications', 'gq-email'),
            static function (): void {
                echo '<p>' . esc_html__('Choose when email logs are posted to Discord, and configure the webhook.', 'gq-email') . '</p>';
            },
            Config::ADMIN_PAGE
        );

        $fields = [
            'enabled' => ['label' => __('Enable Discord logs', 'gq-email'), 'type' => 'checkbox', 'text' => __('Send email logs to Discord', 'gq-email')],
            'webhook_url' => ['label' => __('Webhook URL', 'gq-email'), 'type' => 'text', 'placeholder' => 'https://discord.com/api/webhooks/...'],
            'username' => ['label' => __('Bot username', 'gq-email'), 'type' => 'text', 'placeholder' => 'GQ Email'],
            'notify_sent' => ['label' => __('Notify for sent emails', 'gq-email'), 'type' => 'checkbox', 'text' => __('Post successful sends', 'gq-email')],
            'notify_failed' => ['label' => __('Notify for failed emails', 'gq-email'), 'type' => 'checkbox', 'text' => __('Post failures', 'gq-email')],
            'include_subject' => ['label' => __('Include subject', 'gq-email'), 'type' => 'checkbox', 'text' => __('Include the email subject in messages', 'gq-email')],
            'include_recipients' => ['label' => __('Include recipients', 'gq-email'), 'type' => 'checkbox', 'text' => __('Include recipients in messages', 'gq-email')],
            'timeout_seconds' => ['label' => __('Request timeout (seconds)', 'gq-email'), 'type' => 'number', 'min' => 1, 'max' => 15],
        ];

        foreach ($fields as $id => $args) {
            add_settings_field(
                $id,
                $args['label'],
                [$this, 'renderSettingField'],
                Config::ADMIN_PAGE,
                'gq_email_discord_main',
                array_merge(['id' => $id], $args)
            );
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    public function renderSettingField(array $args): void
    {
        $settings = get_option(Config::OPTION_DISCORD, []);
        $settings = is_array($settings) ? $settings : [];
        $id = (string) $args['id'];
        $value = $settings[$id] ?? '';
        $name = Config::OPTION_DISCORD . '[' . $id . ']';

        switch ($args['type']) {
            case 'checkbox':
                printf(
                    '<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>',
                    esc_attr($name),
                    checked((bool) $value, true, false),
                    esc_html((string) ($args['text'] ?? ''))
                );
                break;
            case 'number':
                printf(
                    '<input type="number" name="%1$s" value="%2$s" min="%3$d" max="%4$d" step="1">',
                    esc_attr($name),
                    esc_attr((string) $value),
                    absint($args['min'] ?? 1),
                    absint($args['max'] ?? 100)
                );
                break;
            case 'text':
            default:
                printf(
                    '<input type="text" class="regular-text" name="%1$s" value="%2$s" placeholder="%3$s">',
                    esc_attr($name),
                    esc_attr((string) $value),
                    esc_attr((string) ($args['placeholder'] ?? ''))
                );
                break;
        }
    }

    public function renderAdminPage(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only tab, page and notice selection.
        $currentTab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : 'logs';
        $subTab = isset($_GET['subtab']) ? sanitize_key(wp_unslash((string) $_GET['subtab'])) : 'general';
        $currentPage = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
        $noticeKey = isset($_GET[Config::NOTICE_ARG]) ? sanitize_key(wp_unslash((string) $_GET[Config::NOTICE_ARG])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if (! in_array($currentTab, ['logs', 'settings', 'test-email'], true)) {
            $currentTab = 'logs';
        }

        if (! in_array($subTab, ['general', 'spam-domains'], true)) {
            $subTab = 'general';
        }

        $tabArgs = [];
        if ($currentTab === 'logs') {
            $tabArgs = [
                'logs' => $this->repository->fetchLogs($currentPage, self::PER_PAGE),
                'currentPage' => $currentPage,
                'totalPages' => max(1, (int) ceil($this->repository->countLogs() / self::PER_PAGE)),
                'resendAction' => Resender::ACTION,
            ];
        } elseif ($currentTab === 'settings') {
            $tabArgs = [
                'devToolsEnabled' => self::devToolsEnabled(),
                'blockedDomains' => (string) get_option(Config::OPTION_BLOCKED_DOMAINS, ''),
            ];
        } else {
            $defaultRecipient = get_option('admin_email');
            $tabArgs = [
                'defaultRecipient' => is_string($defaultRecipient) ? $defaultRecipient : '',
                'defaultSubject' => self::getTestEmailDefaultSubject(),
                'defaultMessage' => self::getTestEmailDefaultMessage(),
            ];
        }

        $notices = $this->notices();

        View::render('admin/main', [
            'title' => __('GQ Email', 'gq-email'),
            'currentTab' => $currentTab,
            'subTab' => $subTab,
            'tabs' => [
                'logs' => __('Logs', 'gq-email'),
                'test-email' => __('Test email', 'gq-email'),
                'settings' => __('Settings', 'gq-email'),
            ],
            'settingsSubTabs' => [
                'general' => __('General', 'gq-email'),
                'spam-domains' => __('Blocked domains', 'gq-email'),
            ],
            'notice' => $notices[$noticeKey] ?? null,
            'tabArgs' => $tabArgs,
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    private function notices(): array
    {
        return [
            'resent' => ['notice notice-success', __('Email resent.', 'gq-email')],
            'resend_failed' => ['notice notice-error', __('The email could not be resent. Check the mail configuration and try again.', 'gq-email')],
            'resend_unavailable' => ['notice notice-warning', __('This log entry does not store enough of the message to resend it.', 'gq-email')],
            'log_not_found' => ['notice notice-error', __('The log entry was not found.', 'gq-email')],
            'invalid_test_email' => ['notice notice-error', __('Enter a valid email address for the test email.', 'gq-email')],
            'test_email_sent' => ['notice notice-success', __('Test email sent.', 'gq-email')],
            'test_email_failed' => ['notice notice-error', __('The test email could not be sent. Check the mail configuration and try again.', 'gq-email')],
            'logs_reset' => ['notice notice-success', __('All email logs were deleted.', 'gq-email')],
            'logs_seeded' => ['notice notice-success', __('50 dummy email logs were added.', 'gq-email')],
        ];
    }

    /**
     * @param array<string, string> $args
     */
    public static function pageUrl(array $args = []): string
    {
        return add_query_arg(array_merge(['page' => Config::ADMIN_PAGE], $args), admin_url('options-general.php'));
    }

    public function handleTestEmail(): void
    {
        $this->authorize();
        check_admin_referer(self::ACTION_TEST_EMAIL);

        $redirectUrl = self::pageUrl(['tab' => 'test-email']);

        $recipient = isset($_POST['to']) ? sanitize_email(wp_unslash((string) $_POST['to'])) : '';
        if ($recipient === '' || ! is_email($recipient)) {
            $this->redirect($redirectUrl, 'invalid_test_email');
        }

        $subject = isset($_POST['subject']) ? sanitize_text_field(wp_unslash((string) $_POST['subject'])) : self::getTestEmailDefaultSubject();
        $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash((string) $_POST['message'])) : self::getTestEmailDefaultMessage();

        $result = wp_mail($recipient, $subject, $message);

        $this->redirect($redirectUrl, $result ? 'test_email_sent' : 'test_email_failed');
    }

    public function handleResetLogs(): void
    {
        $this->authorize();
        check_admin_referer(self::ACTION_RESET_LOGS);

        $this->repository->truncate();

        $this->redirect(self::pageUrl(['tab' => 'settings']), 'logs_reset');
    }

    public function handleSeedLogs(): void
    {
        if (! self::devToolsEnabled()) {
            wp_die(esc_html__('Dummy logs can only be added on local and development environments.', 'gq-email'), 403);
        }

        $this->authorize();
        check_admin_referer(self::ACTION_SEED_LOGS);

        $this->seed(50);

        $this->redirect(self::pageUrl(['tab' => 'settings']), 'logs_seeded');
    }

    /**
     * Inserts `$count` random dummy logs, for local and development testing.
     */
    public function seed(int $count): void
    {
        $domains = ['example.com', 'example.net', 'example.org'];
        $subjects = ['Order confirmation #', 'Welcome to our newsletter', 'Password reset request', 'Account verification', 'Daily digest for ', 'System alert: '];
        $statuses = ['sent', 'failed'];
        $providers = ['ses', 'wp_mail'];

        for ($i = 1; $i <= $count; $i++) {
            $status = $statuses[array_rand($statuses)];
            $provider = $providers[array_rand($providers)];

            $this->repository->insert([
                'created_at_utc' => gmdate('Y-m-d H:i:s', time() - wp_rand(0, 86400 * 30)),
                'status' => $status,
                'provider' => $provider,
                'provider_message_id' => $provider === 'ses' ? 'ses-' . wp_generate_password(16, false) : '',
                'subject' => $subjects[array_rand($subjects)] . ($i + 100),
                'to' => ['user' . $i . '@' . $domains[array_rand($domains)]],
                'from_email' => 'noreply@example.com',
                'headers' => ['From' => 'noreply@example.com'],
                'body_text' => "This is a dummy email body for testing. Seed #{$i}",
                'body_html' => "<p>This is a dummy <strong>HTML</strong> email body for testing. Seed #{$i}</p>",
                'error_code' => $status === 'failed' ? 'connection_timeout' : '',
                'error_message' => $status === 'failed' ? 'Failed to connect to the mail server.' : '',
                'client_ref' => 'seed-' . $i,
                'context' => ['is_seed' => true],
            ]);
        }
    }

    public static function getTestEmailDefaultSubject(): string
    {
        /* translators: %s: Site name. */
        return sprintf(__('Test email from %s', 'gq-email'), wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));
    }

    public static function getTestEmailDefaultMessage(): string
    {
        return sprintf(
            /* translators: 1: Site name, 2: UTC date and time. */
            __("This is a test email sent from %1\$s.\n\nSent at: %2\$s UTC\nIf you received this email, the current wp_mail() setup is working.", 'gq-email'),
            wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            gmdate('Y-m-d H:i:s')
        );
    }

    private function authorize(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to do this.', 'gq-email'), 403);
        }
    }

    private function redirect(string $url, string $notice): never
    {
        wp_safe_redirect(add_query_arg(Config::NOTICE_ARG, $notice, $url));
        exit;
    }
}
