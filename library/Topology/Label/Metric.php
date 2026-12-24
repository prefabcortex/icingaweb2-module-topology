<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Util\PerfData;
use Icinga\Module\Icingadb\Util\PerfDataSet;
use Icinga\Module\Topology\Plan\Value;
use Icinga\Module\Topology\Tests\Label\MetricTest;
use JsonSerializable;

/**
 * One performance data value as a row of a label: name, value and "/ max unit"
 *
 * @see MetricTest
 */
final readonly class Metric implements JsonSerializable
{
    /**
     * @param ?int $series The color it shares with its curve, see {@see TrendChart}
     */
    private function __construct(
        private string $name,
        private string $value,
        private string $suffix,
        private ?int $series = null
    ) {
    }

    public static function of(PerfData $perfdata): ?self
    {
        return self::format(
            $perfdata->getLabel(),
            $perfdata->getValue(),
            $perfdata->getMaximumValue(),
            $perfdata->getUnit()
        );
    }

    /**
     * @return ?self Null if the value is not a number
     */
    public static function format(string $label, mixed $value, mixed $max, mixed $unit): ?self
    {
        if (! is_numeric($value)) {
            return null;
        }

        [$label, $unit] = self::named($label, $unit);
        $suffix = (is_numeric($max) && $max > 0 ? '/ ' . round((float) $max, 1) : '')
            . (is_string($unit) ? " $unit" : '');

        return new self($label, self::number((float) $value), trim($suffix));
    }

    /**
     * The name and the unit of a value: a label like down_mbit is shown as "down ... Mbit"
     *
     * @return array{string, ?string}
     */
    public static function named(string $label, mixed $unit): array
    {
        if (preg_match('/^(.+)_([kmg]?bit|[kmg]?b|ms|s)$/i', $label, $match) === 1) {
            $label = $match[1];
            $unit ??= match (true) {
                str_ends_with($match[2], 'bit') => ucfirst($match[2]),
                str_ends_with($match[2], 'b') => strtoupper($match[2]),
                default => $match[2]
            };
        }

        return [str_replace('_', ' ', $label), is_string($unit) && $unit !== '' ? $unit : null];
    }

    /**
     * A number as the labels show it: a load of 0.42 keeps its decimals
     */
    public static function number(float $value): string
    {
        return (string) round($value, abs($value) < 10 ? 2 : 1);
    }

    /**
     * @return list<array{PerfData, self}> The numeric performance data of a service, each with its row
     */
    public static function allOf(Service $service): array
    {
        /** @var ServiceState $state */
        $state = $service->state;
        $data = $state->performance_data;
        $metrics = [];
        foreach (is_string($data) && $data !== '' ? PerfDataSet::fromString($data) : [] as $perfdata) {
            /** @var PerfData $perfdata */
            $metric = self::of($perfdata);
            if (! ($metric instanceof self)) {
                continue;
            }

            $metrics[] = [$perfdata, $metric];
        }

        return $metrics;
    }

    /**
     * The rows of what is shown that has performance data now, in its order
     *
     * @param list<Value> $values
     * @param array<string, Service> $services By "host!service"
     *
     * @return list<array{Service, PerfData, self}>
     */
    public static function shown(array $values, array $services): array
    {
        $rows = [];
        foreach ($values as $value) {
            $service = $services[$value->service()] ?? null;
            if (! $service instanceof Service) {
                continue;
            }

            foreach (self::allOf($service) as [$perfdata, $metric]) {
                if (! $value->shows($perfdata->getLabel())) {
                    continue;
                }

                // Once, also if chosen alone and with all of its service
                $rows[$value->service() . '!' . $perfdata->getLabel()] ??= [$service, $perfdata, $metric];
            }
        }

        return array_values($rows);
    }

    public function withSeries(int $series): self
    {
        return new self($this->name, $this->value, $this->suffix, $series);
    }

    /**
     * @return array{name: string, value: string, suffix: string, series?: int}
     */
    public function jsonSerialize(): array
    {
        $row = ['name' => $this->name, 'value' => $this->value, 'suffix' => $this->suffix];

        return $this->series === null ? $row : [...$row, 'series' => $this->series];
    }
}
