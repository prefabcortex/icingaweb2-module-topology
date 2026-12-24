<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Forms\ConnectionPropertiesForm;
use Icinga\Module\Topology\Model\Connection;
use ipl\Html\Contract\Form as FormContract;

final class ConnectionController extends Controller
{
    use ChecksAccess;
    use HandlesForms;

    public function editAction(): void
    {
        $connection = $this->editableRow(Connection::class);

        $this->heading($this->translate('Connection'));
        $this->show((new ConnectionPropertiesForm(Database::get(), $connection, new Objects($this->getDb())))->on(
            FormContract::ON_SENT,
            fn() => $this->snapshotBefore($connection->plan_id)
        ));
    }
}
