<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Graph;

use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Label\Metric;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\States;

/**
 * A plan with its states as the items that are drawn
 */
final class Graph
{
    /**
     * @param array<string, ElementType> $types Those of the extensions, by their names
     *
     * @return array<string, GraphItem> By their names in the plan, like "element:3"
     */
    public static function of(Plan $plan, States $states, array $types = []): array
    {
        $service = fn(?string $name): ?Service => $name === null ? null : $states->services[$name] ?? null;
        $rows = fn(array $values): array => Metric::shown($values, $states->services);
        $items = [];

        foreach ($plan->groups as $group) {
            $items[] = new GroupNode($group);
        }

        foreach ($plan->elements as $element) {
            $host = $element->host ?? '';
            $items[] = new ElementNode(
                $element,
                $states->hosts[$host] ?? null,
                $rows($element->info),
                $rows($element->table),
                $rows($element->trend->values ?? []),
                $states->summaries[$host] ?? null,
                $states->problems[$host] ?? [],
                $states->worst,
                $types[$element->type ?? ''] ?? null
            );
        }

        foreach ($plan->connections as $connection) {
            $items[] = new ConnectionEdge(
                $connection,
                $service($connection->service),
                $rows($connection->table),
                $rows($connection->trend->values ?? [])
            );
        }

        return array_column(array_map(fn(GraphItem $item): array => [$item->key(), $item], $items), 1, 0);
    }
}
