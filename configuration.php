<?php

declare(strict_types=1);

/** @var Module $this */

use Icinga\Application\Modules\Module;
use Icinga\Module\Topology\Access\Access;

$this->menuSection(N_('Topology'), [
    'icon'     => 'sitemap',
    'url'      => 'topology',
    'priority' => 16
]);

$this->provideCssFile('editor.less');

$this->providePermission(Access::EDIT_PERMISSION, $this->translate('Arrange the plans for everyone'));
$this->provideRestriction(
    Access::VIEW_RESTRICTION,
    $this->translate('Show only the plans with these names, separated by commas, * stands for any text')
);
$this->provideRestriction(
    Access::EDIT_RESTRICTION,
    $this->translate('Of the plans shown, let only those with these names be arranged, separated by commas')
);

$this->provideConfigTab('database', [
    'title' => $this->translate('Database'),
    'label' => $this->translate('Database'),
    'url'   => 'config/database'
]);
