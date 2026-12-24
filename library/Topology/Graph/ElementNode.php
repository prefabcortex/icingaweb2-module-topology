<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Graph;

use Icinga\Module\Icingadb\Common\Links;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Model\ServicestateSummary;
use Icinga\Module\Icingadb\Util\PerfData;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Label\Above;
use Icinga\Module\Topology\Label\Label;
use Icinga\Module\Topology\Label\Metric;
use Icinga\Module\Topology\Label\Stat;
use Icinga\Module\Topology\Label\Tip;
use Icinga\Module\Topology\Plan\Element;
use Icinga\Module\Topology\Plan\Value;

/**
 * An element as node: a box with the state of its host, the states of its services and the performance data it shows.
 * With a worst service, the box has its state and the {@see Stat} above it.
 *
 * An element of a type of an extension has the name of its type: a script of the extension draws what the extension
 * says it shows. Without that extension it is drawn as a box, so it can still be seen and deleted.
 */
final class ElementNode extends GraphItem
{
    /**
     * @param list<array{Service, PerfData, Metric}> $info Above it, the first {@see Value::MAX_INFO} show
     * @param list<array{Service, PerfData, Metric}> $table In its box
     * @param list<array{Service, PerfData, Metric}> $curves In its trend
     * @param ?ServicestateSummary $summary The services of its host
     * @param list<Service> $problems The services of its host that are not fine, the worst first
     * @param bool $worst Whether the worst of them is shown if the host is up
     * @param ?ElementType $type Null for an element of the module, or if no extension has its type
     */
    public function __construct(
        Element $element,
        ?Host $host,
        array $info,
        array $table,
        array $curves,
        ?ServicestateSummary $summary,
        array $problems,
        bool $worst,
        ?ElementType $type = null
    ) {
        /** @var ?HostState $state */
        $state = $host?->state;
        $problem = $worst && $state?->getStateText() === 'up' ? $problems[0] ?? null : null;
        /** @var ?ServiceState $problemState */
        $problemState = $problem?->state;
        $colored = self::state($problemState ?? $state);
        $this->classes = $type instanceof ElementType ? 'typed' : ($element->shape === 'box' ? null : $element->shape);
        $lines = $this->lines($element);

        parent::__construct(self::id($element->id), [
            'parent'   => $element->group === null ? null : GroupNode::id($element->group),
            'type'     => $element->type,
            'sized'    => $type?->resizable === true ? true : null,
            'bare'     => $type?->framed === false ? true : null,
            'steady'   => $type?->fades === false ? true : null,
            ...$colored,
            'problem'  => self::problem($state),
            'tip'      => $host instanceof Host ? Tip::ofHost($host, $element->label, $problems) : null,
            'url'      => $host instanceof Host ? Links::host($host)->getAbsoluteUrl() : null,
            'services' => $this->serviceStates($summary),
            'label'    => new Label(
                // Something to see and click
                $type instanceof ElementType || $element->label !== '' ? $element->label : $element->type ?? '',
                $element->icon,
                $table,
                $curves,
                $element->trend,
                $element->showAddress ? $host?->address : null
            ),
            'above'    => $lines === 0 ? null : new Above(
                $lines,
                array_column(array_slice($info, 0, Value::MAX_INFO), 2),
                $problem instanceof Service ? new Stat($problem) : null
            )
        ]);
    }

    public static function id(int $element): string
    {
        return "element:$element";
    }

    /**
     * The lines above it, by what it shows and not by the state, so a problem coming or going moves nothing:
     * its values and one line for the worst service of its host
     */
    private function lines(Element $element): int
    {
        $info = array_sum(array_map(
            fn(Value $value): int => $value->label === null ? Value::MAX_INFO : 1,
            $element->info
        ));

        return min($info, Value::MAX_INFO) + ($element->host === null ? 0 : 1);
    }

    /**
     * @return ?array<string, int>
     */
    private function serviceStates(?ServicestateSummary $summary): ?array
    {
        if (! $summary instanceof ServicestateSummary) {
            return null;
        }

        // Like Icinga's badges, the handled ones apart
        $states = array_filter([
            'critical'         => $summary->services_critical_unhandled,
            'critical-handled' => $summary->services_critical_handled,
            'warning'          => $summary->services_warning_unhandled,
            'warning-handled'  => $summary->services_warning_handled,
            'unknown'          => $summary->services_unknown_unhandled,
            'unknown-handled'  => $summary->services_unknown_handled,
            'ok'               => $summary->services_ok,
            'pending'          => $summary->services_pending
        ], fn($count): bool => $count > 0);

        return $states === [] ? null : $states;
    }
}
