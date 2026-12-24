<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model\Behavior;

use ipl\Orm\Contract\PropertyBehavior;

/**
 * pdo_mysql returns floats as floats, pdo_pgsql as strings
 */
final class FloatCast extends PropertyBehavior
{
    public function fromDb(mixed $value, mixed $key, mixed $context): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    public function toDb(mixed $value, mixed $key, mixed $context): mixed
    {
        return $value;
    }
}
