<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Util\PerfData;
use Icinga\Module\Topology\Plan\Trend;
use Icinga\Module\Topology\Tests\Label\LabelTest;
use JsonSerializable;

/**
 * What an element, connection or group shows: a title with an icon. An element or connection can have performance
 * data, a table for each service, an element the address of its host under its title.
 * With a trend and the Graphite module, a chart follows. The JavaScript draws it, see label.js.
 *
 * @see LabelTest
 */
final readonly class Label implements JsonSerializable
{
    /**
     * @param list<array{Service, PerfData, Metric}> $rows See {@see Metric::shown()}
     * @param list<array{Service, PerfData, Metric}> $curves The rows of the trend
     */
    public function __construct(
        private string $title,
        private ?string $icon = null,
        private array $rows = [],
        private array $curves = [],
        private ?Trend $trend = null,
        private ?string $address = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $chart = $this->trend instanceof Trend && $this->curves !== [] && TrendChart::isAvailable()
            ? TrendChart::fetch(
                array_map(fn(array $curve): array => [$curve[0], $curve[1]], $this->curves),
                $this->trend
            )
            : null;

        return array_filter([
            'title'   => $this->title,
            'icon'    => $this->icon,
            'address' => $this->address === '' ? null : $this->address,
            'tables'  => $this->tables($chart instanceof TrendChart ? $this->curves : []),
            'trend'   => $chart
        ], fn(string|array|TrendChart|null $value): bool => $value !== null && $value !== []);
    }

    /**
     * The rows by service, with its name if there are several. A row has the color of its curve, a curve without
     * row gets one.
     *
     * @param list<array{Service, PerfData, Metric}> $drawn The curves the chart draws
     *
     * @return list<array{service?: string, rows: list<Metric>}>
     */
    private function tables(array $drawn): array
    {
        $key = fn(array $row): string => spl_object_id($row[0]) . '!' . $row[1]->getLabel();
        $rows = array_combine(array_map($key, $this->rows), $this->rows);
        foreach ($drawn as $i => [$service, $perfdata, $metric]) {
            $rows[$key([$service, $perfdata])] = [$service, $perfdata, $metric->withSeries(TrendChart::series($i))];
        }

        $tables = [];
        foreach ($rows as [$service, , $metric]) {
            $tables[spl_object_id($service)] ??= ['service' => $service->display_name, 'rows' => []];
            $tables[spl_object_id($service)]['rows'][] = $metric;
        }

        return count($tables) > 1
            ? array_values($tables)
            : array_map(fn(array $table): array => ['rows' => $table['rows']], array_values($tables));
    }
}
