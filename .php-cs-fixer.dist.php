<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())
    ->setRules(['@PSR12' => true, 'array_syntax' => ['syntax' => 'short'], 'ordered_imports' => true, 'no_unused_imports' => true])
    ->setUsingCache(false)
    ->setFinder(
        Finder::create()
            ->in(__DIR__)
            ->exclude(['vendor', 'node_modules', '.agents', '.git', 'templates'])
            ->name('*.php')
            ->ignoreDotFiles(false)
    );
