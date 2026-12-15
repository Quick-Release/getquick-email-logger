<?php

/**
 * `php -l` on every PHP file the repository owns.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$files = new RegexIterator(
    new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)),
    '/\.php$/'
);

$failed = 0;
$checked = 0;
foreach ($files as $file) {
    $path = $file->getPathname();
    if (preg_match('#/(vendor|node_modules|\.git)/#', substr($path, strlen($root))) === 1) {
        continue;
    }

    $checked++;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $output, $status);
    if ($status !== 0) {
        $failed++;
        fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
    }
    $output = [];
}

fwrite(STDOUT, sprintf('Linted %d PHP files, %d failed.%s', $checked, $failed, PHP_EOL));
exit($failed === 0 ? 0 : 1);
