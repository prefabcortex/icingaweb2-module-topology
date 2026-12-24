<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector;

// All sets that are not deprecated. Left out: namedArgs (style only).
return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/application',
        __DIR__ . '/library',
        __DIR__ . '/configuration.php',
        __DIR__ . '/test/php',
    ])
    // Only to know their classes
    ->withAutoloadPaths([
        __DIR__ . '/../icingaweb2/library',
        __DIR__ . '/../icinga-php-library/vendor',
        __DIR__ . '/../icinga-php-thirdparty/vendor',
        __DIR__ . '/../icingadb-web/application',
        __DIR__ . '/../icingadb-web/library',
        __DIR__ . '/../icingaweb2-module-graphite/library',
    ])
    ->withPhpSets(php82: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        typeDeclarationDocblocks: true,
        privatization: true,
        rectorPreset: true,
    )
    ->withSkip([
        // The database returns the sums as string or null
        AddArrayFunctionClosureParamTypeRector::class => [__DIR__ . '/library/Topology/Graph/ElementNode.php'],
    ])
    ->withImportNames(removeUnusedImports: true)
    ->withCache('/tmp/rector');
