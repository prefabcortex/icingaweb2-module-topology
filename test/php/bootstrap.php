<?php

declare(strict_types=1);

use ipl\I18n\NoopTranslator;
use ipl\I18n\StaticTranslator;

// The module's own classes come from Composer (autoload-dev), ipl and Icinga Web's libraries from the parent folder
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 3) . '/icinga-php-library/vendor/autoload.php';

// Icinga Web and Icinga DB Web are not installed with Composer, the tests need the logger and the hosts
spl_autoload_register(function (string $class): void {
    $icingadb = 'Icinga\\Module\\Icingadb\\';
    if (str_starts_with($class, $icingadb)) {
        $file = '/icingadb-web/library/Icingadb/' . substr($class, strlen($icingadb));
    } elseif (str_starts_with($class, 'Icinga\\') && ! str_starts_with($class, 'Icinga\\Module\\')) {
        $file = '/icingaweb2/library/' . $class;
    } else {
        return;
    }

    $file = dirname(__DIR__, 3) . str_replace('\\', '/', $file) . '.php';
    if (! is_file($file)) {
        return;
    }

    require $file;
});

// The texts stay English
StaticTranslator::$instance = new NoopTranslator();
