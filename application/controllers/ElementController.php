<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Forms\EditForm;

final class ElementController extends Controller
{
    use ChecksAccess;
    use HandlesForms;

    /**
     * Connects, groups, moves or deletes what is marked, see {@see EditForm}
     */
    public function changeAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new EditForm(Database::get(), $plan->id), 'Invalid edit');
    }
}
