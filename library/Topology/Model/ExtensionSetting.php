<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use ipl\Orm\Model;

/**
 * What an extension has stored for a plan, element, group or connection
 *
 * @property int $id
 * @property ?int $plan_id
 * @property ?int $element_id
 * @property ?int $group_id
 * @property ?int $connection_id
 * @property string $module The name of the module that extends
 * @property string $settings JSON
 */
final class ExtensionSetting extends Model
{
    public function getTableName(): string
    {
        return 'extension_setting';
    }

    public function getKeyName(): string
    {
        return 'id';
    }

    /** @return list<string> */
    public function getColumns(): array
    {
        return ['plan_id', 'element_id', 'group_id', 'connection_id', 'module', 'settings'];
    }
}
