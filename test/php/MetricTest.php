<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use Icinga\Module\Topology\Label\Metric;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MetricTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed, mixed, mixed, list<string>}>
     */
    public static function rows(): iterable
    {
        yield 'small values keep two decimals' => ['load1', '0.4237', null, null, ['load1', '0.42', '']];
        yield 'big values keep one decimal' => ['rta', '123.456', null, 'ms', ['rta', '123.5', 'ms']];
        yield 'max goes before the unit' => ['memory', 980, 1024, 'MB', ['memory', '980', '/ 1024 MB']];
        yield 'zero max is not shown' => ['used', 5, 0, '%', ['used', '5', '%']];
        yield 'underscores become spaces' => ['disk_free', 3, null, null, ['disk free', '3', '']];
        yield 'unit in the label is taken out' => ['down_mbit', 80, null, null, ['down', '80', 'Mbit']];
        yield 'unit of the data wins over the label' => ['size_gb', 2, null, 'B', ['size', '2', 'B']];
    }

    /**
     * @param list<string> $cells name, value and suffix
     */
    #[DataProvider('rows')]
    public function testFormatsOneValue(string $label, mixed $value, mixed $max, mixed $unit, array $cells): void
    {
        [$name, $shown, $suffix] = $cells;

        self::assertSame(
            ['name' => $name, 'value' => $shown, 'suffix' => $suffix],
            Metric::format($label, $value, $max, $unit)?->jsonSerialize()
        );
    }

    public function testKeepsTheColorOfItsCurve(): void
    {
        self::assertSame(
            ['name' => 'load1', 'value' => '1', 'suffix' => '', 'series' => 2],
            Metric::format('load1', 1, null, null)?->withSeries(2)->jsonSerialize()
        );
    }

    public function testSkipsValuesThatAreNotNumbers(): void
    {
        self::assertNull(Metric::format('state', 'on', null, null));
    }
}
