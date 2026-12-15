<?php

declare(strict_types=1);

namespace GetQuick\Email\Tests\Integration;

use GetQuick\Email\Admin\AdminManager;
use GetQuick\Email\Plugin;

final class AdminTest extends TestCase
{
    public function set_up(): void
    {
        parent::set_up();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        set_current_screen('dashboard');
    }

    public function tear_down(): void
    {
        set_current_screen('front');
        unset($_GET['tab'], $_GET['subtab']);
        parent::tear_down();
    }

    public function testProductionHasNoDummyLogSeeder(): void
    {
        self::assertSame('production', wp_get_environment_type());
        self::assertFalse(AdminManager::devToolsEnabled());

        (new AdminManager(Plugin::getInstance()->repository()))->registerHooks();
        self::assertFalse(has_action('admin_post_' . AdminManager::ACTION_SEED_LOGS));

        $_GET['tab'] = 'settings';
        $html = $this->render();
        self::assertStringNotContainsString(AdminManager::ACTION_SEED_LOGS, $html);
        self::assertStringContainsString(AdminManager::ACTION_RESET_LOGS, $html);
    }

    public function testLogValuesAreEscaped(): void
    {
        self::assertTrue(Plugin::getInstance()->repository()->insert($this->event([
            'subject' => '<script>alert("s")</script>',
            'to' => ['"><img src=x onerror=alert(1)>@example.com'],
            'provider' => '<b>p</b>',
            'provider_message_id' => '<i>id</i>',
            'status' => '<svg onload=1>',
        ])));

        $html = $this->render();

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<svg', $html);
        self::assertStringNotContainsString('<b>p</b>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testRenderingRequiresManageOptions(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));

        self::assertSame('', $this->render());
    }

    private function render(): string
    {
        ob_start();
        (new AdminManager(Plugin::getInstance()->repository()))->renderAdminPage();

        return (string) ob_get_clean();
    }
}
