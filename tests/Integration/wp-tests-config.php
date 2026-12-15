<?php

/**
 * WordPress test-suite configuration. Points at a disposable database only:
 * the suite drops and recreates every table in it.
 */

declare(strict_types=1);

define('ABSPATH', dirname(__DIR__, 2) . '/vendor/roots/wordpress-no-content/');

define('DB_NAME', getenv('GQ_EMAIL_TEST_DB_NAME') ?: 'gq_email_tests');
define('DB_USER', getenv('GQ_EMAIL_TEST_DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('GQ_EMAIL_TEST_DB_PASSWORD') ?: 'root');
define('DB_HOST', getenv('GQ_EMAIL_TEST_DB_HOST') ?: '127.0.0.1:33061');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

$table_prefix = 'wptests_';

define('WP_TESTS_DOMAIN', 'example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'GQ Email tests');
define('WP_PHP_BINARY', 'php');
define('WPLANG', '');
define('WP_DEBUG', true);
define('WP_ENVIRONMENT_TYPE', 'production');
