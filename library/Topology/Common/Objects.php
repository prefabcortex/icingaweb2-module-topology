<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Module\Icingadb\Common\Auth;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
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
     * The hosts to choose from, with their state
     *
     * @return Query<Host>
     */
    public function hosts(): Query
    {
        return $this->restrict(Host::on($this->db)->with('state')->orderBy('display_name')->limit(1000));
    }

    /**
     * @return Query<Service>
     */
    public function services(): Query
    {
        return $this->restrict(Service::on($this->db));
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
