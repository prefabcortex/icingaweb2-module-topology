<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use Icinga\Module\Topology\Plan\Value;
use ipl\Orm\Model;

/**
 * Performance data an element or connection shows: one value of a service, or all of them, in the order they were added
 *
 * @see Value
 *
 * @property int $id
 * @property ?int $element_id
 * @property ?int $connection_id
 * @property string $place Where it is shown, see Value
 * @property string $host
 * @property string $service
 * @property ?string $label The performance data label, null for all of the service
 */
final class ShownValue extends Model
{
    public function getTableName(): string
    {
        return 'shown_value';
    }

    public function getKeyName(): string
    {
        return 'id';
    }

    /** @return list<string> */
    public function getColumns(): array
    {
        return ['element_id', 'connection_id', 'place', 'host', 'service', 'label'];
    }
}
