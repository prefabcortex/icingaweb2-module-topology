<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Module\Topology\Forms\EditForm;
use Icinga\Module\Topology\Forms\ElementForm;
use Icinga\Module\Topology\Forms\ElementPropertiesForm;
use Icinga\Module\Topology\Model\Element;
use ipl\Html\Contract\Form as FormContract;

final class ElementController extends Controller
{
    use ChecksAccess;
    use HandlesForms;

    /**
     * Adds the element of a host or tool dropped on the plan, see {@see ElementForm}
     */
    public function addAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new ElementForm(
            Database::get(),
            $plan->id,
            new Objects($this->getDb()),
            Extensions::types(Extensions::all())
        ), 'Invalid element');
    }

    /**
     * Connects, groups, moves or deletes what is marked, see {@see EditForm}
     */
    public function changeAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new EditForm(Database::get(), $plan->id), 'Invalid edit');
    }

    public function editAction(): void
    {
        $element = $this->editableRow(Element::class);

        $this->heading($this->translate('Element'));
        $this->show((new ElementPropertiesForm(Database::get(), $element, new Objects($this->getDb())))->on(
            FormContract::ON_SENT,
            fn() => $this->snapshotBefore($element->plan_id)
        ));
    }
}
