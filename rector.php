<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;

// Automated refactoring (#18). Dry run: composer rector; apply: composer rector:fix.
return RectorConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withSkip([
        __DIR__ . '/src/Kernel.php',
        // Doctrine hydrates entities and proxies by writing their properties.
        ReadOnlyPropertyRector::class => [__DIR__ . '/src/Entity'],
        ReadOnlyClassRector::class => [__DIR__ . '/src/Entity'],
    ])
    ->withPhpSets(php84: true)
    ->withComposerBased(doctrine: true, phpunit: true, symfony: true)
    ->withAttributesSets(symfony: true, doctrine: true)
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true, earlyReturn: true)
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
