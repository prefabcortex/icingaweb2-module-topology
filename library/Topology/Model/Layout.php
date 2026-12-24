<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use ipl\Orm\Model;

/**
 * Where the elements are in a view of a plan
 *
 * @property int $plan_id
 * @property string $view The direction of the plan and the groups collapsed in it, see topology.js
 * @property string $positions JSON, the position of each node by its id
 */
final class Layout extends Model
{
    public function getTableName(): string
    {
        return 'layout';
    }

    /** @return list<string> */
    public function getKeyName(): array
    {
        return ['plan_id', 'view'];
    }

    /** @return list<string> */
    public function getColumns(): array
    {
        return ['plan_id', 'view', 'positions'];
    }
}
