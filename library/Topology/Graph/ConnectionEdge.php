<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Graph;

use Icinga\Module\Icingadb\Common\Links;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Util\PerfData;
use Icinga\Module\Topology\Label\Label;
use Icinga\Module\Topology\Label\Metric;
use Icinga\Module\Topology\Label\Tip;
use Icinga\Module\Topology\Plan\Connection;
use Icinga\Module\Topology\Plan\Element;
use Icinga\Module\Topology\Plan\Group;

/**
 * A connection as edge between two elements or groups, with the state of its service and the performance data it shows
 */
final class ConnectionEdge extends GraphItem
{
    /**
     * @param list<array{Service, PerfData, Metric}> $table At its label, see {@see Metric::shown()}
     * @param list<array{Service, PerfData, Metric}> $curves In its trend
     */
    public function __construct(Connection $connection, ?Service $service, array $table, array $curves)
    {
        /** @var ?ServiceState $state */
        $state = $service?->state;
        /** @var ?Host $host */
        $host = $service?->host;

        parent::__construct("connection:$connection->id", [
            'source'   => $this->end($connection->from),
            'target'   => $this->end($connection->to),
            'label'    => $connection->label === '' && $table === [] && $curves === []
                ? null
                : new Label($connection->label, null, $table, $curves, $connection->trend),
            ...self::state($state),
            'problem'  => self::problem($state),
            'tip'      => ! $service instanceof Service || $host === null ? null : Tip::ofService($service, $host),
            'url'      => ! $service instanceof Service || $host === null
                ? null
                : Links::service($service, $host)->getAbsoluteUrl()
        ]);
    }

    private function end(Element|Group $end): string
    {
        return $end instanceof Group ? GroupNode::id($end->id) : ElementNode::id($end->id);
    }
}
