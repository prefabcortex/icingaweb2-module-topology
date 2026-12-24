<?php

declare(strict_types=1);

/** @var Module $this */

use Icinga\Application\Modules\Module;

$this->provideConfigTab('database', [
    'title' => $this->translate('Database'),
    'label' => $this->translate('Database'),
    'url'   => 'config/database'
]);
