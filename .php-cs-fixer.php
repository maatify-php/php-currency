<?php

/**
 * Formatting baseline for maatify/php-currency: php-cs-fixer's non-risky
 * @PER-CS3x0 preset over src/, scripts/, tests/, and examples/.
 */

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = Finder::create()
    ->in([
        __DIR__ . '/src',
        __DIR__ . '/scripts',
        __DIR__ . '/tests',
        __DIR__ . '/examples',
    ])
    ->append([__FILE__])
    ->name('*.php');

return (new Config())
    ->setRiskyAllowed(false)
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules([
        '@PER-CS3x0' => true,
    ])
    ->setFinder($finder)
    ->setUsingCache(false);
