<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Module\Icingadb\Common\Auth;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use ipl\Orm\Model;
use ipl\Orm\Query;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;

/**
 * The hosts and services of Icinga DB the user may see
 */
final readonly class Objects
{
    use Auth;

    /** How many hosts of a host group become a group of a plan at once, more in one group are hard to read */
    public const MAX_GROUP = 50;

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
     * The host groups of some hosts, to filter the hosts by them
     *
     * @param list<string> $hosts Their names
     *
     * @return array<string, array<string, string>> By the name of the host: the display names of its groups by
     * their names
     */
    public function hostGroups(array $hosts): array
    {
        if ($hosts === []) {
            return [];
        }

        // One row for each group of each host
        $query = Host::on($this->db)
            ->columns(['name', 'group_name' => 'hostgroup.name', 'group_label' => 'hostgroup.display_name'])
            ->filter(Filter::equal('name', $hosts));

        $groups = [];
        foreach ($this->restrict($query) as $host) {
            $name = $host->group_name;
            $label = $host->group_label;
            if (! is_string($name) || ! is_string($label)) {
                continue;
            }

            $groups[$host->name][$name] = $label;
        }

        return $groups;
    }

    /**
     * The hosts of a host group the user may see, by their display names
     *
     * @param int $limit How many at most
     *
     * @return list<Host>
     */
    public function hostsOf(string $group, int $limit): array
    {
        $query = Host::on($this->db)
            ->filter(Filter::equal('hostgroup.name', $group))
            ->orderBy('display_name')
            ->limit($limit);

        return iterator_to_array($this->restrict($query), false);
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
