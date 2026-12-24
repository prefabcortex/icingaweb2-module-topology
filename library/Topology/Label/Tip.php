<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Model\State;
use Icinga\Module\Topology\Tests\Label\TipTest;
use ipl\Web\Widget\TimeSince;

/**
 * What the tooltip of an element or connection says about its host or service, as data for tip.js
 *
 * @see TipTest
 *
 * @phpstan-type Shown array{state: string, handled?: true}
 * @phpstan-type About array{name?: string, state: string, handled?: true, since?: string, output?: string,
 *     services?: list<array{name: string, state: string, handled?: true}>, more?: int}
 */
final class Tip
{
    /** How many services with a problem are named, tip.js shows as many of a group */
    public const MAX_SERVICES = 5;

    public const MAX_OUTPUT = 200;

    /**
     * @param string $label Of the element, the name of the host is only sent if it differs
     * @param list<Service> $services Those not fine, the worst first
     *
     * @return About
     */
    public static function ofHost(Host $host, string $label, array $services): array
    {
        /** @var HostState $state */
        $state = $host->state;
        $problems = [];
        foreach ($services as $service) {
            /** @var ServiceState $serviceState */
            $serviceState = $service->state;
            if (! $serviceState->is_problem) {
                continue;
            }

            $problems[] = ['name' => $service->display_name, ...self::state($serviceState)];
        }

        $more = count($problems) - self::MAX_SERVICES;

        return [
            ...($host->name === $label ? [] : ['name' => $host->name]),
            ...self::about($state),
            ...($problems === [] ? [] : ['services' => array_slice($problems, 0, self::MAX_SERVICES)]),
            ...($more > 0 ? ['more' => $more] : [])
        ];
    }

    /**
     * @return About
     */
    public static function ofService(Service $service, Host $host): array
    {
        /** @var ServiceState $state */
        $state = $service->state;

        return ['name' => "$host->name: $service->display_name", ...self::about($state)];
    }

    /**
     * @return array{state: string, handled?: true, since?: string, output?: string}
     */
    private static function about(State $state): array
    {
        $since = $state->last_state_change?->getTimestamp() ?? 0;
        $output = mb_strimwidth(trim(explode("\n", trim($state->output ?? ''), 2)[0]), 0, self::MAX_OUTPUT, '…');

        return [
            ...self::state($state),
            // As Icinga DB Web shows it, like "for 5m 3s"
            ...($since > 0 ? ['since' => strip_tags((new TimeSince($since))->render())] : []),
            ...($output === '' ? [] : ['output' => $output])
        ];
    }

    /**
     * @return Shown
     */
    private static function state(State $state): array
    {
        return [
            'state' => $state->getStateText(),
            ...($state->is_problem && $state->is_handled ? ['handled' => true] : [])
        ];
    }
}
