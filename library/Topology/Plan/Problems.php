<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Model\State;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Model\Element as ElementModel;
use Icinga\Module\Topology\Tests\Plan\ProblemsTest;
use ipl\Orm\Model;
use ipl\Orm\Query;
use ipl\Sql\Connection as Db;
use ipl\Stdlib\Filter;
use ipl\Stdlib\Filter\Condition;

/**
 * Counts the unhandled problems in each plan: its hosts that are down and their services. A host counts once per plan.
 *
 * @see ProblemsTest
 */
final readonly class Problems
{
    public const CRITICAL = 'critical';

    public const WARNING = 'warning';

    public function __construct(private Db $topology, private Objects $objects)
    {
    }

    /**
     * Adds a problem to the numbers of a plan: critical and down to the red one, all others to the yellow one
     *
     * @param array<int, array{critical: int, warning: int}> $counts By plan id
     *
     * @return array<int, array{critical: int, warning: int}>
     */
    public static function add(array $counts, int $plan, string $state): array
    {
        $counts[$plan] ??= [self::CRITICAL => 0, self::WARNING => 0];
        $counts[$plan][in_array($state, ['critical', 'down'], true) ? self::CRITICAL : self::WARNING]++;

        return $counts;
    }

    /**
     * @return array<int, array{critical: int, warning: int}> By plan id, without the plans that have no problem
     */
    public function count(): array
    {
        $plans = [];
        foreach (ElementModel::on($this->topology)->filter(Filter::like('host', '*')) as $element) {
            $plans[(string) $element->host][$element->plan_id] = $element->plan_id;
        }

        return $plans === [] ? [] : $this->ofHosts($plans);
    }

    /**
     * @param non-empty-array<array<int, int>> $plans The ids of the plans each host is on, by its name
     *
     * @return array<int, array{critical: int, warning: int}>
     */
    private function ofHosts(array $plans): array
    {
        $hosts = Filter::equal('host.name', array_map(strval(...), array_keys($plans)));
        $counts = [];
        $add = function (string $host, State $state) use ($plans, &$counts): void {
            foreach ($plans[$host] ?? [] as $plan) {
                $counts = self::add($counts, $plan, GraphItem::nameOf($state));
            }
        };

        $down = Host::on($this->objects->db)->columns(['host.name', 'state.soft_state', 'state.is_reachable']);
        foreach ($this->unhandled($down, $hosts, [1]) as $host) {
            /** @var HostState $state */
            $state = $host->state;
            $add($host->name, $state);
        }

        // Icinga counts a service that is not reachable as handled
        $services = Service::on($this->objects->db)
            ->columns(['host.name', 'state.soft_state'])
            ->filter(Filter::equal('state.is_reachable', 'y'));
        foreach ($this->unhandled($services, $hosts, [1, 2, 3]) as $service) {
            /** @var Host $host */
            $host = $service->host;
            /** @var ServiceState $state */
            $state = $service->state;
            $add($host->name, $state);
        }

        return $counts;
    }

    /**
     * @template TModel of Model
     * @param Query<TModel> $query
     * @param list<int> $states
     *
     * @return Query<TModel>
     */
    private function unhandled(Query $query, Condition $hosts, array $states): Query
    {
        $query->filter(Filter::all(
            $hosts,
            Filter::equal('state.soft_state', $states),
            Filter::equal('state.is_handled', 'n')
        ));

        return $this->objects->restrict($query);
    }
}
