<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Extension;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Hostgroupsummary;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\ServicegroupSummary;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\HostReading;
use ipl\Stdlib\Filter;

/**
 * The host groups and service groups of Icinga DB with what the user may see of them, for the extensions
 */
final class Groups
{
    public const HOSTS = 'hosts';

    public const SERVICES = 'services';

    /** How many hosts of a group an extension gets at most */
    private const MAX_HOSTS = 100;

    /** @var array<string, array<string, ?GroupReading>> By the kind of group and its name, null for one not there */
    private array $groups = [self::HOSTS => [], self::SERVICES => []];

    public function __construct(private readonly Objects $objects)
    {
    }

    /**
     * Asks for those not asked for yet, with one query
     *
     * @param self::HOSTS|self::SERVICES $kind
     * @param list<string> $names
     */
    public function load(string $kind, array $names): void
    {
        $missing = array_values(array_diff(array_unique($names), array_keys($this->groups[$kind])));
        if ($missing === []) {
            return;
        }

        foreach ($missing as $name) {
            $this->groups[$kind][$name] = null;
        }

        // The summaries count only what the user may see. A group with nothing left is still there, with no hosts,
        // as in the list of Icinga DB Web.
        $query = $kind === self::SERVICES
            ? ServicegroupSummary::on($this->objects->db)
            : Hostgroupsummary::on($this->objects->db);
        // Each part of the summary counts on its own, so each is filtered, as Icinga DB Web does it
        $column = $kind === self::SERVICES ? 'servicegroup.name' : 'hostgroup.name';
        foreach ($query->getUnions() as $part) {
            $part->filter(Filter::equal($column, $missing));
        }

        foreach ($this->objects->restrict($query) as $group) {
            if (! $group instanceof Hostgroupsummary && ! $group instanceof ServicegroupSummary) {
                continue;
            }

            $this->groups[$kind][$group->name] = new GroupReading(
                $group->name,
                $group->display_name,
                $group instanceof Hostgroupsummary ? $this->counts([
                    'down'         => $group->hosts_down_unhandled,
                    'down-handled' => $group->hosts_down_handled,
                    'pending'      => $group->hosts_pending,
                    'up'           => $group->hosts_up
                ]) : [],
                $this->services($group)
            );
        }
    }

    /**
     * @param self::HOSTS|self::SERVICES $kind
     */
    public function get(string $kind, string $name): ?GroupReading
    {
        $this->load($kind, [$name]);

        return $this->groups[$kind][$name] ?? null;
    }

    /**
     * @return list<HostReading> The worst first
     */
    public function hosts(string $group, bool $problems, int $limit): array
    {
        $filter = Filter::all(Filter::equal('hostgroup.name', $group));
        if ($problems) {
            $filter->add(Filter::equal('state.is_problem', 'y'));
        }

        $query = Host::on($this->objects->db)
            ->with('state')
            ->filter($filter)
            ->orderBy('state.severity', 'desc')
            ->orderBy('display_name')
            ->limit(max(1, min(self::MAX_HOSTS, $limit)));

        $hosts = [];
        foreach ($this->objects->restrict($query) as $host) {
            /** @var HostState $state */
            $state = $host->state;
            $hosts[] = new HostReading(
                $host->name,
                $host->display_name,
                $state->getStateText(),
                $state->is_problem && $state->is_handled
            );
        }

        return $hosts;
    }

    /**
     * @return array<string, int>
     */
    private function services(Hostgroupsummary|ServicegroupSummary $group): array
    {
        return $this->counts([
            'critical'         => $group->services_critical_unhandled,
            'critical-handled' => $group->services_critical_handled,
            'unknown'          => $group->services_unknown_unhandled,
            'unknown-handled'  => $group->services_unknown_handled,
            'warning'          => $group->services_warning_unhandled,
            'warning-handled'  => $group->services_warning_handled,
            'pending'          => $group->services_pending,
            'ok'               => $group->services_ok
        ]);
    }

    /**
     * @param array<string, mixed> $counts As the database gives them
     *
     * @return array<string, int> Those above zero
     */
    private function counts(array $counts): array
    {
        return array_filter(
            array_map(fn(mixed $count): int => is_numeric($count) ? (int) $count : 0, $counts),
            fn(int $count): bool => $count > 0
        );
    }
}
