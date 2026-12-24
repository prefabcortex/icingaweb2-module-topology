<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Topology\Forms\DatabaseConfigForm;
use ipl\Web\Compat\CompatController;

/**
 * Module configuration: where the plans are stored
 */
final class ConfigController extends CompatController
{
    public function init(): void
    {
        $this->assertPermission('config/modules');

        parent::init();
    }

    public function databaseAction(): void
    {
        foreach ($this->Module()->getConfigTabs()->activate('database')->getTabs() as $name => $tab) {
            $this->tabs->add((string) $name, $tab);
        }

        $this->addContent((new DatabaseConfigForm())->handleRequest($this->getServerRequest()));
    }
}
