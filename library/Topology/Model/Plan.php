<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use ipl\Orm\Behavior\BoolCast;
use ipl\Orm\Behaviors;
use ipl\Orm\Model;
use ipl\Sql\Connection;

/**
 * A plan, shown as a tab, with how it is shown unless the URL says otherwise
 *
 * @property int $id
 * @property string $name Unique
 * @property bool $worst
 * @property bool $focus
 * @property bool $highlight
 * @property string $line_style curved, straight or angular
 * @property string $direction right or down
 * @property ?string $collapse Ids of the collapsed groups, comma-separated
 */
final class Plan extends Model
{
    /**
     * @return array<int, self> By id, in the order of the tabs
     */
    public static function all(Connection $db): array
    {
        $plans = [];
        foreach (self::on($db)->orderBy('id') as $plan) {
            $plans[$plan->id] = $plan;
        }

        return $plans;
    }

    public function getTableName(): string
    {
        return 'plan';
    }

    public function getKeyName(): string
    {
        return 'id';
    }

    /** @return list<string> */
    public function getColumns(): array
    {
        return ['name', 'worst', 'focus', 'highlight', 'line_style', 'direction', 'collapse'];
    }

    public function createBehaviors(Behaviors $behaviors): void
    {
        $behaviors->add(new BoolCast(['worst', 'focus', 'highlight']));
    }
}
