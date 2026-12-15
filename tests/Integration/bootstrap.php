<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

require_once $root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');
$testsDir = $root . '/vendor/wp-phpunit/wp-phpunit';

require_once $testsDir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', static function () use ($root): void {
    require $root . '/gq-email.php';
});

require $testsDir . '/includes/bootstrap.php';
require_once __DIR__ . '/TestCase.php';
