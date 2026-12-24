<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Icingadb\Common\ServiceStates;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Util\PerfData;
use Icinga\Module\Icingadb\Util\PerfDataSet;
use JsonSerializable;

/**
 * Why a service is the worst of its host: its worst performance data value, or the name of the service if none
 * crossed a limit
 */
final readonly class Stat implements JsonSerializable
{
    public function __construct(private Service $service)
    {
    }

    /**
     * @return array{state: string, handled?: true, name?: string, row?: Metric}
     */
    public function jsonSerialize(): array
    {
        /** @var ServiceState $state */
        $state = $this->service->state;
        $perfdata = $this->worst($state);
        $crossed = in_array($perfdata?->getState(), [ServiceStates::WARNING, ServiceStates::CRITICAL], true);
        $metric = $crossed ? Metric::of($perfdata) : null;

        return [
            'state' => $state->getStateText(),
            ...($state->is_handled ? ['handled' => true] : []),
            ...($metric instanceof Metric ? ['row' => $metric] : ['name' => $this->service->display_name])
        ];
    }

    private function worst(ServiceState $state): ?PerfData
    {
        $data = $state->performance_data;
        $worst = null;
        foreach (is_string($data) && $data !== '' ? PerfDataSet::fromString($data) : [] as $perfdata) {
            /** @var PerfData $perfdata */
            if ($worst !== null && ! $perfdata->worseThan($worst)) {
                continue;
            }

            $worst = $perfdata;
        }

        return $worst;
    }
}
