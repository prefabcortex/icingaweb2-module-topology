<?php

declare(strict_types=1);

/** @var Module $this */

use Icinga\Application\Modules\Module;

$this->menuSection(N_('Topology'), [
    'icon'     => 'sitemap',
    'url'      => 'topology',
    'priority' => 16
]);

$this->provideConfigTab('database', [
    'title' => $this->translate('Database'),
    'label' => $this->translate('Database'),
    'url'   => 'config/database'
]);
