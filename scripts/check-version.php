<?php

/**
 * Release consistency: the plugin header, GQ_EMAIL_VERSION and the newest
 * CHANGELOG release agree. With --expected-version=<tag> (v-prefixed or not),
 * they must also equal the tag being released.
 *
 *   php scripts/check-version.php
 *   php scripts/check-version.php --expected-version=v2.0.0
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$main = (string) file_get_contents($root . '/gq-email.php');
$changelog = (string) file_get_contents($root . '/CHANGELOG.md');

$errors = [];
$semver = '/^\d+\.\d+\.\d+$/';

$header = preg_match('/^\s*\*\s*Version:\s*(\S+)\s*$/m', $main, $m) === 1 ? $m[1] : null;
$constant = preg_match("/define\('GQ_EMAIL_VERSION',\s*'([^']+)'\)/", $main, $m) === 1 ? $m[1] : null;
$releasedLine = preg_match('/^## (\d+\.\d+\.\d+)\b.*$/m', $changelog, $m) === 1 ? $m : null;
$released = $releasedLine[1] ?? null;

if ($header === null || preg_match($semver, $header) !== 1) {
    $errors[] = 'gq-email.php has no X.Y.Z "Version:" header.';
}
if ($constant !== $header) {
    $errors[] = sprintf('GQ_EMAIL_VERSION is %s but the header says %s.', var_export($constant, true), var_export($header, true));
}
if ($released !== $header) {
    $errors[] = sprintf('The newest CHANGELOG release is %s but the header says %s.', var_export($released, true), var_export($header, true));
}

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--expected-version=')) {
        $expected = ltrim(substr($arg, strlen('--expected-version=')), 'v');
        if (preg_match($semver, $expected) !== 1) {
            $errors[] = sprintf('The tag %s is not vX.Y.Z.', $arg);
        } elseif ($expected !== $header) {
            $errors[] = sprintf('The tag is v%s but gq-email.php declares %s.', $expected, (string) $header);
        } elseif (stripos((string) ($releasedLine[0] ?? ''), 'unreleased') !== false) {
            $errors[] = sprintf('CHANGELOG still calls %s Unreleased; give it its release date.', $expected);
        }
    } else {
        $errors[] = sprintf('Unknown argument %s.', $arg);
    }
}

if ($errors !== []) {
    fwrite(STDERR, implode(PHP_EOL, $errors) . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, sprintf('Version %s is consistent.%s', $header, PHP_EOL));
