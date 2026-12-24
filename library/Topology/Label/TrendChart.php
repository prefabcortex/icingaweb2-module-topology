<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Application\Config;
use Icinga\Application\Icinga;
use Icinga\Application\Logger;
use Icinga\Authentication\Auth;
use Icinga\Module\Graphite\Graphing\GraphingTrait;
use Icinga\Module\Graphite\Graphing\GraphiteWebClient;
use Icinga\Module\Graphite\Util\MacroTemplate;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Util\PerfData;
use Icinga\Module\Topology\Plan\Trend;
use Icinga\Module\Topology\Tests\Label\TrendChartTest;
use Icinga\Util\Json;
use Icinga\Web\Url;
use Icinga\Web\UrlParams;
use JsonSerializable;
use Throwable;

/**
 * A sparkline of performance data, one curve per value, with the values from Graphite
 *
 * @see TrendChartTest
 */
final readonly class TrendChart implements JsonSerializable
{
    /** How many colors the curves have, see module.less */
    private const COLORS = 4;

    /**
     * @param array<int, list<?array{float, float}>> $series The points (time, value) by position of the value
     */
    public function __construct(
        private array $series,
        private float $max,
        private string $duration
    ) {
    }

    /**
     * @param list<array{Service, PerfData}> $curves
     *
     * @return ?self Null if Graphite has no values or fails
     */
    public static function fetch(array $curves, Trend $trend): ?self
    {
        try {
            /** @var list<array{target: string, datapoints: list<array{?float, int}>}> $result */
            $result = Json::decode(self::client()->request(Url::fromPath('render')->setParams(
                (new UrlParams())
                    ->add('from', "-{$trend->seconds()}s")
                    ->add('format', 'json')
                    ->addValues('target', array_map(self::target(...), $curves, array_keys($curves)))
            )), true);
        } catch (Throwable $throwable) {
            Logger::error('Topology: no values from Graphite: %s', $throwable);

            return null;
        }

        // Without a configured max, the max of the data or of the values
        $max = $trend->max ?? 0.0;
        foreach ($trend->max === null ? $curves : [] as [, $perfdata]) {
            $max = max($max, (float) $perfdata->getMaximumValue());
        }

        $series = [];
        foreach ($result as $target) {
            $points = array_map(
                fn(array $p): ?array => $p[0] === null ? null : [(float) $p[1], $p[0]],
                $target['datapoints']
            );
            if (array_filter($points) === []) {
                continue;
            }

            $series[(int) $target['target']] = $points;
            foreach ($trend->max === null ? array_filter($points) : [] as [, $value]) {
                $max = max($max, $value);
            }
        }

        return $series === [] ? null : new self($series, $max > 0 ? $max : 1.0, $trend->duration);
    }

    /**
     * The color of the curve at this position
     */
    public static function series(int $i): int
    {
        return $i % self::COLORS;
    }

    public static function isAvailable(): bool
    {
        return Icinga::app()->getModuleManager()->hasLoaded('graphite')
            && Auth::getInstance()->hasPermission('module/graphite');
    }

    /**
     * The curves with their points from 0 to 1: the time from the first to the last one, the value up to the max.
     * A curve bridges what has no value, e.g. between the checks of a slow interval.
     *
     * @return array{duration: string, curves: list<array{series: int, points: list<array{float, float}>}>}
     */
    public function jsonSerialize(): array
    {
        $from = INF;
        $to = -INF;
        foreach ($this->series as $points) {
            foreach (array_filter($points) as [$time]) {
                $from = min($from, $time);
                $to = max($to, $time);
            }
        }

        $span = max($to - $from, 1);
        $curves = [];
        foreach ($this->series as $i => $points) {
            $curves[] = ['series' => self::series($i), 'points' => array_map(fn(array $point): array => [
                round(($point[0] - $from) / $span, 4),
                round(min($point[1] / $this->max, 1), 4)
            ], array_values(array_filter($points)))];
        }

        return ['duration' => $this->duration, 'curves' => $curves];
    }

    /**
     * @param array{Service, PerfData} $curve
     */
    private static function target(array $curve, int $i): string
    {
        [$service, $perfdata] = $curve;
        /** @var Host $host */
        $host = $service->host;
        // Like the Graphite module: only what cannot end the target or call a function. The dot stays in labels.
        $escape = fn(string $name, string $keep = ''): string => (string) preg_replace(
            '/[^a-zA-Z0-9\-:^$#%' . $keep . ']/',
            '_',
            $name
        );

        $template = Config::module('graphite')->get('icinga', 'graphite_writer_service_name_template');
        $prefix = (new MacroTemplate(
            is_string($template) ? $template : 'icinga2.$host.name$.services.$service.name$.$service.check_command$'
        ))->resolve([
            'host.name'             => $escape($host->name),
            'service.name'          => $escape($service->name),
            'service.check_command' => $escape($service->checkcommand_name)
        ]);

        $label = str_replace('::', '.', $escape($perfdata->getLabel(), '.'));

        return sprintf("alias(%s.perfdata.%s.value, '%d')", $prefix, $label, $i);
    }

    private static function client(): GraphiteWebClient
    {
        // The trait has to be used by a class
        $graphing = new class {
            use GraphingTrait;
        };

        return $graphing::getMetricsDataSource()->getClient();
    }
}
