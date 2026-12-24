<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Topology\Plan\Trend;
use Icinga\Module\Topology\Plan\Value;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrendTest extends TestCase
{
    /**
     * @return iterable<string, array{?string}>
     */
    public static function invalidDurations(): iterable
    {
        yield 'zero' => ['0m'];
        yield 'unknown unit' => ['1x'];
        yield 'no unit' => ['15'];
        yield 'empty' => [''];
        yield 'null' => [null];
    }

    public function testReadsAValidDuration(): void
    {
        $values = [new Value('fw', 'wan', 'in')];
        $trend = Trend::of('30m', $values, 100.0);

        self::assertInstanceOf(Trend::class, $trend);
        self::assertSame('30m', $trend->duration);
        self::assertSame($values, $trend->values);
        self::assertSame(100.0, $trend->max);
    }

    #[DataProvider('invalidDurations')]
    public function testRejectsAnInvalidDuration(?string $duration): void
    {
        self::assertNull(Trend::of($duration, [new Value('fw', 'wan')], null));
    }

    public function testNeedsSomethingToDraw(): void
    {
        self::assertNull(Trend::of('1h', [], null));
    }

    public function testMaxOfZeroMeansNoMax(): void
    {
        self::assertNull(Trend::of('1h', [new Value('fw', 'wan')], 0.0)?->max);
    }

    public function testCountsSeconds(): void
    {
        $values = [new Value('fw', 'wan')];

        self::assertSame(90 * 60, Trend::of('90m', $values, null)?->seconds());
        self::assertSame(2 * 3600, Trend::of('2h', $values, null)?->seconds());
        self::assertSame(86400, Trend::of('1d', $values, null)?->seconds());
    }
}
