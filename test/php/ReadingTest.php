<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Hook;

use Icinga\Module\Topology\Hook\V1\Reading;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReadingTest extends TestCase
{
    /**
     * @return array<string, array{Reading, ?float}>
     */
    public static function parts(): array
    {
        return [
            'of its maximum'           => [new Reading(250, 1000), 0.25],
            'from its minimum'         => [new Reading(15, 20, 10), 0.5],
            'not above one'            => [new Reading(1500, 1000), 1.0],
            'not below zero'           => [new Reading(-5, 100), 0.0],
            'without a maximum'        => [new Reading(5), null],
            'a maximum of zero'        => [new Reading(5, 0), null],
            'a maximum below the minimum' => [new Reading(5, 10, 20), null]
        ];
    }

    /**
     * @return array<string, array{Reading, string}>
     */
    public static function levels(): array
    {
        return [
            'below both'                  => [new Reading(10, warning: 80, critical: 90), 'ok'],
            'at the warning threshold'    => [new Reading(80, warning: 80, critical: 90), 'warning'],
            'above the critical one'      => [new Reading(95, warning: 80, critical: 90), 'critical'],
            'no thresholds'               => [new Reading(95), 'ok'],
            'only a critical one'         => [new Reading(95, critical: 90), 'critical'],
            'low is bad and it is high'   => [new Reading(50, warning: 20, critical: 10), 'ok'],
            'low is bad and it is low'    => [new Reading(15, warning: 20, critical: 10), 'warning'],
            'low is bad and it is lowest' => [new Reading(5, warning: 20, critical: 10), 'critical']
        ];
    }

    #[DataProvider('parts')]
    public function testThePartIsTheValueOnItsRange(Reading $reading, ?float $part): void
    {
        self::assertSame($part, $reading->part());
    }

    public function testThePartTakesAnotherMaximum(): void
    {
        self::assertSame(0.5, (new Reading(50, 1000))->part(100));
    }

    #[DataProvider('levels')]
    public function testTheLevelIsWhatTheThresholdsSay(Reading $reading, string $level): void
    {
        self::assertSame($level, $reading->level());
    }

    public function testTunedTakesTheNumbersOfTheUserOverThoseOfTheCheck(): void
    {
        $reading = new Reading(42, 100, 0, 'Mbit', 80, 90, 'down');
        $tuned = $reading->tuned(
            ['load_max' => '50', 'load_warning' => 30, 'load_critical' => '', 'load_min' => 'x', 'other_max' => 7],
            'load'
        );

        self::assertSame(50.0, $tuned->max);
        self::assertSame(0.0, $tuned->min);
        self::assertSame(30.0, $tuned->warning);
        self::assertSame(90.0, $tuned->critical);
        self::assertSame('Mbit', $tuned->unit);
        self::assertSame('down', $tuned->name);
        self::assertSame('warning', $tuned->level());
        // The reading itself is as it was
        self::assertSame(100.0, $reading->max);
    }

    public function testTheTextIsAsThePlanShowsValues(): void
    {
        self::assertSame('890.5 Mbit', (new Reading(890.49, unit: 'Mbit'))->text());
        self::assertSame('0.42', (new Reading(0.4211))->text());
        self::assertSame('-3.5 %', (new Reading(-3.5, unit: '%'))->text());
    }
}
