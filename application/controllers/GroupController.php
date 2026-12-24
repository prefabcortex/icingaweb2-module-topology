<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Forms\GroupPropertiesForm;
use Icinga\Module\Topology\Model\ElementGroup;
use ipl\Html\Contract\Form as FormContract;

final class GroupController extends Controller
{
    use ChecksAccess;
    use HandlesForms;

    public function editAction(): void
    {
        $group = $this->editableRow(ElementGroup::class);

        $this->heading($this->translate('Group', 'noun'));
        $this->show((new GroupPropertiesForm(Database::get(), $group, new Objects($this->getDb())))->on(
            FormContract::ON_SENT,
            fn() => $this->snapshotBefore($group->plan_id)
        ));
    }
}
