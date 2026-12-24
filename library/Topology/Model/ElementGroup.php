<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use ipl\Orm\Model;

/**
 * A group of elements, may be inside another group
 *
 * @property int $id
 * @property int $plan_id
 * @property ?int $parent_id
 * @property string $label
 * @property ?string $icon
 */
final class ElementGroup extends Model
{
    public function getTableName(): string
    {
        return 'element_group';
    }

    public function getKeyName(): string
    {
        return 'id';
    }

    /** @return list<string> */
    public function getColumns(): array
    {
        return ['plan_id', 'parent_id', 'label', 'icon'];
    }
}
