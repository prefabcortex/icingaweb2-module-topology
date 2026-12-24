<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Topology\Tests\Plan\TrendTest;

/**
 * Performance data over time, drawn as a chart
 *
 * @see TrendTest
 */
final readonly class Trend
{
    /**
     * @param string $duration Like 30m, 1h or 1d
     * @param list<Value> $values What to draw
     * @param ?float $max The top of the scale, if null the maximum of the data
     */
    public function __construct(
        public string $duration,
        public array $values,
        public ?float $max
    ) {
    }

    /**
     * @param list<Value> $values
     *
     * @return ?self Null if the duration is not valid or there is nothing to draw
     */
    public static function of(?string $duration, array $values, ?float $max): ?self
    {
        if (! self::isDuration($duration) || $values === []) {
            return null;
        }

        return new self($duration, $values, $max > 0 ? $max : null);
    }

    /**
     * Whether it is like 30m, 1h or 1d
     *
     * @phpstan-assert-if-true string $duration
     */
    public static function isDuration(mixed $duration): bool
    {
        return is_string($duration) && preg_match('/^[1-9]\d*[mhd]$/', $duration) === 1;
    }

    public function seconds(): int
    {
        return (int) $this->duration * ['m' => 60, 'h' => 3600, 'd' => 86400][substr($this->duration, -1)];
    }
}
