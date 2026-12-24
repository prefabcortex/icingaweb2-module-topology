<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use Icinga\Module\Topology\Label\TrendChart;
use PHPUnit\Framework\TestCase;

final class TrendChartTest extends TestCase
{
    public function testPointsGoFromZeroToOne(): void
    {
        $chart = new TrendChart([[[100.0, 5.0], [150.0, 10.0], [200.0, 0.0]]], 10.0, '30m');

        self::assertSame([
            'duration' => '30m',
            'curves'   => [['series' => 0, 'points' => [[0.0, 0.5], [0.5, 1.0], [1.0, 0.0]]]]
        ], $chart->jsonSerialize());
    }

    public function testAValueAboveTheMaxIsAtTheTop(): void
    {
        $chart = new TrendChart([[[0.0, 30.0], [60.0, 5.0]]], 10.0, '1h');

        self::assertSame([[0.0, 1.0], [1.0, 0.5]], $chart->jsonSerialize()['curves'][0]['points']);
    }

    public function testACurveBridgesWhatHasNoValue(): void
    {
        $chart = new TrendChart([[[0.0, 1.0], null, [60.0, 1.0]]], 1.0, '1h');

        self::assertSame([[0.0, 1.0], [1.0, 1.0]], $chart->jsonSerialize()['curves'][0]['points']);
    }

    public function testEachCurveHasItsColor(): void
    {
        $points = [[0.0, 1.0], [60.0, 1.0]];
        $chart = new TrendChart([0 => $points, 1 => $points, 4 => $points], 1.0, '1h');

        self::assertSame([0, 1, 0], array_column($chart->jsonSerialize()['curves'], 'series'));
    }
}
