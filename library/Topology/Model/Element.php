<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use Icinga\Module\Topology\Model\Behavior\FloatCast;
use ipl\Orm\Behaviors;
use ipl\Orm\Model;

/**
 * A box in the plan with the state of its host and the performance data it shows, see {@see ShownValue}
 *
 * @property int $id
 * @property int $plan_id
 * @property ?int $group_id
 * @property ?string $type Of an extension, like "topologygauges-dial", else an element of the module
 * @property string $label
 * @property ?string $icon
 * @property string $shape How it is drawn: box, junction (a point where lines meet), ellipse, hexagon,
 *     diamond, cloud, database, queue, stack, shield, document, virtual (a box with a dashed border) or one of an
 *     extension, like "topologyshapes-router"
 * @property ?string $host
 * @property string $show_address Whether the address of its host is under its label, y or n
 * @property ?string $trend How far back its trend goes, like 30m, 1h or 1d
 * @property ?float $trend_max The top of the trend scale
 */
final class Element extends Model
{
    public function getTableName(): string
    {
        return 'element';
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
            'group_id',
            'type',
            'label',
            'icon',
            'shape',
            'host',
            'show_address',
            'trend',
            'trend_max'
        ];
    }

    public function createBehaviors(Behaviors $behaviors): void
    {
        $behaviors->add(new FloatCast(['trend_max']));
    }
}
