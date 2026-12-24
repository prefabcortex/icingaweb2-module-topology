<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use Icinga\Module\Topology\Model\Behavior\FloatCast;
use ipl\Orm\Behaviors;
use ipl\Orm\Model;

/**
 * A line between two elements or groups. Each end is an element or a group. Its service colors it,
 * the performance data it shows is in {@see ShownValue}.
 *
 * @property int $id
 * @property int $plan_id
 * @property ?int $from_id
 * @property ?int $from_group_id
 * @property ?int $to_id
 * @property ?int $to_group_id
 * @property ?string $label
 * @property ?string $service As "host!service"
 * @property ?string $trend How far back its trend goes, like 30m, 1h or 1d
 * @property ?float $trend_max The top of the trend scale
 */
final class Connection extends Model
{
    public function getTableName(): string
    {
        return 'connection';
    }

    public function getKeyName(): string
    {
        return 'id';
    }

    /** @return list<string> */
    public function getColumns(): array
    {
        return [
            'plan_id',
            'from_id',
            'from_group_id',
            'to_id',
            'to_group_id',
            'label',
            'service',
            'trend',
            'trend_max'
        ];
    }

    public function createBehaviors(Behaviors $behaviors): void
    {
        $behaviors->add(new FloatCast(['trend_max']));
    }
}
