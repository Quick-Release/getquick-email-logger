<?php
/**
 * Main admin page.
 *
 * @var string                                $title
 * @var string                                $currentTab
 * @var string                                $subTab
 * @var array<string, string>                 $tabs
 * @var array<string, string>                 $settingsSubTabs
 * @var array{0: string, 1: string}|null      $notice
 * @var array<string, mixed>                  $tabArgs
 */

declare(strict_types=1);

use GetQuick\Email\Admin\AdminManager;
use GetQuick\Email\Utils\View;

if (! defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap">
    <h1><?php echo esc_html($title); ?></h1>

    <nav class="nav-tab-wrapper">
        <?php foreach ($tabs as $tab => $label) : ?>
            <a href="<?php echo esc_url(AdminManager::pageUrl(['tab' => $tab])); ?>" class="<?php echo esc_attr($currentTab === $tab ? 'nav-tab nav-tab-active' : 'nav-tab'); ?>"><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (is_array($notice)) : ?>
        <div class="<?php echo esc_attr($notice[0]); ?>"><p><?php echo esc_html($notice[1]); ?></p></div>
    <?php endif; ?>

    <div class="gq-email-content" style="margin-top: 20px;">
        <?php if ($currentTab === 'settings') : ?>
            <ul class="subsubsub">
                <?php $last = array_key_last($settingsSubTabs); ?>
                <?php foreach ($settingsSubTabs as $tabId => $label) : ?>
                    <li>
                        <a href="<?php echo esc_url(AdminManager::pageUrl(['tab' => 'settings', 'subtab' => $tabId])); ?>" class="<?php echo esc_attr($subTab === $tabId ? 'current' : ''); ?>"><?php echo esc_html($label); ?></a>
                        <?php if ($tabId !== $last) : ?> | <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <br class="clear">
        <?php endif; ?>

        <?php
        if ($currentTab === 'settings') {
            View::render($subTab === 'spam-domains' ? 'admin/tabs/spam-domains' : 'admin/tabs/settings', $tabArgs);
        } elseif ($currentTab === 'test-email') {
            View::render('admin/tabs/test-email', $tabArgs);
        } else {
            View::render('admin/tabs/logs', $tabArgs);
        }
        ?>
    </div>
</div>
