<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Model;

use Icinga\Model\Schema as IcingaSchema;

/**
 * The versions of the schema, as Icinga Web's own
 */
final class Schema extends IcingaSchema
{
    public function getTableName(): string
    {
        return 'topology_schema';
    }
}
