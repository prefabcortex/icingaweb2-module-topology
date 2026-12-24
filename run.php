<?php

declare(strict_types=1);

/** @var Module $this */

use Icinga\Application\Modules\Module;
use Icinga\Module\Topology\ProvidedHook\DbMigration;

$this->provideHook('DbMigration', DbMigration::class);
