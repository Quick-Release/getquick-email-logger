<?php

declare(strict_types=1);

// One phpunit.xml.dist, two suites: pick the bootstrap from --testsuite.
$argv = $GLOBALS['argv'] ?? [];
$suite = 'unit';
foreach ($argv as $index => $arg) {
    if ($arg === '--testsuite' && isset($argv[$index + 1])) {
        $suite = (string) $argv[$index + 1];
    } elseif (str_starts_with((string) $arg, '--testsuite=')) {
        $suite = substr((string) $arg, strlen('--testsuite='));
    }
}

if ($suite === 'integration') {
    require __DIR__ . '/Integration/bootstrap.php';
} elseif ($suite === 'unit') {
    require __DIR__ . '/Unit/bootstrap.php';
} else {
    fwrite(STDERR, "Run one suite at a time: --testsuite unit or --testsuite integration.\n");
    exit(1);
}
