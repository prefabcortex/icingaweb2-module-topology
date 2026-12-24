<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Graph;

use Icinga\Module\Topology\Label\Label;
use Icinga\Module\Topology\Plan\Group;

/**
 * A group as compound node, a frame around its elements
 */
final class GroupNode extends GraphItem
{
    protected ?string $classes = 'group';

    public function __construct(Group $group)
    {
        parent::__construct(self::id($group->id), [
            'parent' => $group->parent === null ? null : self::id($group->parent),
            'label'  => new Label($group->label, $group->icon)
        ]);
    }

    public static function id(int $group): string
    {
        return "group:$group";
    }
}
