<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Module\Icingadb\Common\Auth;
use ipl\Orm\Model;
use ipl\Orm\Query;
use ipl\Sql\Connection;

/**
 * The hosts and services of Icinga DB the user may see
 */
final readonly class Objects
{
    use Auth;

    public function __construct(public Connection $db)
    {
    }

    /**
     * Leaves out what the user may not see. Call it last, it looks at the relations and columns of the query.
     *
     * @template TModel of Model
     * @param Query<TModel> $query
     *
     * @return Query<TModel>
     */
    public function restrict(Query $query): Query
    {
        $this->applyRestrictions($query);

        return $query;
    }
}
