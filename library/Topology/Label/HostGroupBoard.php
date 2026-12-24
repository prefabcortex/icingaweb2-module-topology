<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\HostReading;
use Icinga\Module\Topology\Tests\Label\HostGroupBoardTest;

/**
 * What a host group shows now, as public/js/hostgroup.js gets it
 *
 * @see HostGroupBoardTest
 */
final class HostGroupBoard
{
    /** The states of services that are a problem, the worst first */
    private const PROBLEMS = [
        'critical', 'unknown', 'warning', 'critical-handled', 'unknown-handled', 'warning-handled'
    ];

    /**
     * @param ?GroupReading $reading Null if there is no such group or the user may see none of its hosts
     * @param list<HostReading> $down Its hosts that are down, the worst first
     *
     * @return array{name: string, total?: int, hosts?: list<array{string, int}>, services?: list<array{string, int}>,
     *     list?: list<array{string, string}>, more?: int} The counts are each a state and how many are in it
     */
    public static function of(HostGroupTile $tile, ?GroupReading $reading, array $down = []): array
    {
        if (! $reading instanceof GroupReading) {
            return ['name' => $tile->group ?? ''];
        }

        $pairs = fn(array $states, array $counts): array => array_values(array_filter(array_map(
            fn(string $state): ?array => ($counts[$state] ?? 0) > 0 ? [$state, $counts[$state]] : null,
            $states
        )));
        $listed = array_slice($down, 0, $tile->list);
        $problems = ($reading->hosts['down'] ?? 0) + ($reading->hosts['down-handled'] ?? 0);

        return [
            'name'  => $reading->label === '' ? $reading->name : $reading->label,
            'total' => array_sum($reading->hosts),
            'hosts' => $pairs(GroupReading::HOSTS, $reading->hosts),
            ...($tile->services ? ['services' => $pairs(self::PROBLEMS, $reading->services)] : []),
            'list'  => array_map(
                fn(HostReading $host): array => [$host->label, $host->handled ? "$host->state-handled" : $host->state],
                $listed
            ),
            'more'  => $tile->list === 0 ? 0 : max(0, $problems - count($listed))
        ];
    }

    /**
     * The state of the tile in the plan: the worst of its hosts, and of their services if it shows them
     *
     * @return ?array{string, bool} The state and whether it is handled, null for a group without hosts
     */
    public static function state(HostGroupTile $tile, GroupReading $reading): ?array
    {
        $seen = $tile->services ? $reading : new GroupReading($reading->name, $reading->label, $reading->hosts, []);
        $worst = $seen->worst();
        if ($worst === null) {
            return null;
        }

        $handled = str_ends_with($worst, '-handled');

        return [$handled ? substr($worst, 0, -strlen('-handled')) : $worst, $handled];
    }
}
