<?php

declare(strict_types=1);

/** @var Module $this */

use Icinga\Application\Modules\Module;
use Icinga\Module\Topology\ProvidedHook\DbMigration;
use Icinga\Module\Topology\ProvidedHook\HostGroupElement;
use Icinga\Module\Topology\ProvidedHook\NoteElement;
use Icinga\Module\Topology\ProvidedHook\PlanElement;

$this->provideHook('DbMigration', DbMigration::class);
// Always: these elements are part of a plan, like what the extensions add
$this->provideHook('Topology/V1/Extension', PlanElement::class, true);
$this->provideHook('Topology/V1/Extension', NoteElement::class, true);
$this->provideHook('Topology/V1/Extension', HostGroupElement::class, true);
