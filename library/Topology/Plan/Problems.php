<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Model\State;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Module\Topology\Extension\Settings;
use Icinga\Module\Topology\Graph\ElementNode;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Model\Element as ElementModel;
use Icinga\Module\Topology\ProvidedHook\PlanElement;
use Icinga\Module\Topology\Tests\Plan\ProblemsTest;
use ipl\Orm\Model;
use ipl\Orm\Query;
use ipl\Sql\Connection as Db;
use ipl\Stdlib\Filter;
use ipl\Stdlib\Filter\Condition;

/**
 * Counts the unhandled problems in each plan: its hosts that are down, their services, and the elements an extension
 * gave the state of a problem. A host counts once per plan. The plans it shows as elements add theirs.
 *
 * @see ProblemsTest
 */
final class Problems
{
    public const CRITICAL = 'critical';

    public const WARNING = 'warning';

    /**
     * Counted once for a page: for its tabs and for the plans that are elements of its plan
     *
     * @var ?array<int, array{critical: int, warning: int}>
     */
    private static ?array $counted = null;

    public function __construct(
        private readonly Db $topology,
        private readonly Objects $objects,
        private readonly Readings $readings
    ) {
    }

    /**
     * Adds the elements an extension gave the state of a problem, each once. The extensions are asked once for the
     * elements of all plans.
     *
     * @param array<int, array{critical: int, warning: int}> $counts By plan id
     * @param array<int, Element> $elements Those of all plans, without the plans among them
     * @param array<int, int> $plans The ids of their plans, by the ids of the elements
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module
     * @param array<string, array<string, array<string, mixed>>> $settings See {@see Settings::ofPlan()}
     *
     * @return array<int, array{critical: int, warning: int}>
     */
    public static function withElements(
        array $counts,
        array $elements,
        array $plans,
        array $extensions,
        array $settings,
        Readings $readings
    ): array {
        $items = [];
        $owners = [];
        foreach ($elements as $element) {
            $items[ElementNode::id($element->id)] = new ElementNode($element, null, [], [], [], null, [], false);
            $owners[explode('-', (string) $element->type)[0]] = true;
        }

        // Without elements of its own an extension has no state to give
        $asked = array_intersect_key($extensions, $owners);
        Extensions::decorate($asked, new Plan([], $elements, [], []), $items, $settings, $readings);
        foreach ($elements as $element) {
            foreach ($items[ElementNode::id($element->id)]->problems() as $state) {
                $counts = self::add($counts, $plans[$element->id], $state);
            }
        }

        return $counts;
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
     * Adds to each plan the numbers of all plans below it: those it shows as elements, those they show and so on.
     * Each counts once, so plans can show each other.
     *
     * @param array<int, array{critical: int, warning: int}> $counts By plan id
     * @param array<int, list<int>> $shown The ids of the plans each plan shows
     * @param array<int, string> $names Of all plans by their ids
     * @param Access $access A plan the user may not see adds nothing, nor does what is only below it
     *
     * @return array<int, array{critical: int, warning: int}>
     */
    public static function withPlans(array $counts, array $shown, array $names, Access $access): array
    {
        $sums = [];
        foreach (array_keys($counts + $shown) as $plan) {
            $below = [$plan => true];
            $next = [$plan];
            while ($next !== []) {
                foreach ($shown[array_pop($next)] ?? [] as $id) {
                    if (isset($below[$id]) || ! isset($names[$id]) || ! $access->sees($names[$id])) {
                        continue;
                    }

                    $below[$id] = true;
                    $next[] = $id;
                }
            }

            $added = array_intersect_key($counts, $below);
            if ($added === []) {
                continue;
            }

            $sums[$plan] = [
                self::CRITICAL => array_sum(array_column($added, self::CRITICAL)),
                self::WARNING  => array_sum(array_column($added, self::WARNING))
            ];
        }

        return $sums;
    }

    /**
     * @return array<int, array{critical: int, warning: int}> By plan id, without the plans that have no problem
     */
    public function count(): array
    {
        return self::$counted ??= $this->counted();
    }

    /**
     * @return array<int, array{critical: int, warning: int}>
     */
    private function counted(): array
    {
        $hosts = [];
        $elements = [];
        $plans = [];
        $filter = Filter::any(Filter::like('host', '*'), Filter::like('type', '*'));
        foreach (ElementModel::on($this->topology)->filter($filter) as $row) {
            if ($row->host !== null) {
                $hosts[$row->host][$row->plan_id] = $row->plan_id;
            }

            if ($row->type === null) {
                continue;
            }

            $plans[$row->id] = $row->plan_id;
            $elements[$row->id] = new Element(
                $row->id,
                $row->label,
                $row->icon,
                $row->shape,
                $row->host,
                false,
                null,
                [],
                [],
                null,
                $row->type
            );
        }

        $counts = $hosts === [] ? [] : $this->ofHosts($hosts);
        if ($elements === []) {
            return $counts;
        }

        $settings = Settings::ofPlan($this->topology, new Plan([], $elements, [], []));
        $isPlan = fn(Element $element): bool => $element->type === 'topology-' . PlanElement::TYPE;
        $tiles = array_filter($elements, $isPlan);
        $others = array_diff_key($elements, $tiles);
        $counts = self::withElements($counts, $others, $plans, Extensions::all(), $settings, $this->readings);
        $shown = [];
        foreach (array_keys($tiles) as $id) {
            $plan = PlanElement::target($settings['topology'][ElementNode::id($id)] ?? []);
            if ($plan === null) {
                continue;
            }

            $shown[$plans[$id]][] = $plan;
        }

        return $shown === []
            ? $counts
            : self::withPlans($counts, $shown, (new StoredPlans())->names(), Access::ofUser());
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
