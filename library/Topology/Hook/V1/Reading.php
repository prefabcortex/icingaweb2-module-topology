<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Module\Topology\Label\Metric;
use Icinga\Module\Topology\Tests\Hook\ReadingTest;

/**
 * One value of the performance data of a service, as it is now
 *
 * @see ReadingTest
 */
final readonly class Reading
{
    /**
     * @param ?string $unit As the plan shows it, like "Mbit" or "%"
     * @param ?float $warning From where on the check warns, if it says so
     * @param ?float $critical From where on the check is critical, if it says so
     * @param string $name As the plan shows it, like "down" for "down_mbit"
     */
    public function __construct(
        public float $value,
        public ?float $max = null,
        public ?float $min = null,
        public ?string $unit = null,
        public ?float $warning = null,
        public ?float $critical = null,
        public string $name = ''
    ) {
    }

    /**
     * How much of its range it is, from 0 to 1
     *
     * @param ?float $max Instead of its own maximum
     *
     * @return ?float Null without a maximum greater than its minimum
     */
    public function part(?float $max = null): ?float
    {
        $max ??= $this->max;
        $min = $this->min ?? 0.0;

        return $max === null || $max <= $min ? null : max(0.0, min(1.0, ($this->value - $min) / ($max - $min)));
    }

    /**
     * With the numbers the user set in the fields of {@see Section::addMeter()}, where there are any
     *
     * @param array<string, mixed> $settings Of the item, see {@see Item::$settings}
     * @param string $name The name the fields were added with
     */
    public function tuned(array $settings, string $name = 'value'): self
    {
        $set = fn(string $part): ?float => is_numeric($settings["{$name}_$part"] ?? null)
            ? (float) $settings["{$name}_$part"]
            : null;

        return new self(
            $this->value,
            $set('max') ?? $this->max,
            $set('min') ?? $this->min,
            $this->unit,
            $set('warning') ?? $this->warning,
            $set('critical') ?? $this->critical,
            $this->name
        );
    }

    /**
     * What its thresholds say about it. A critical threshold below the warning one means that low values are bad.
     *
     * @return 'ok'|'warning'|'critical'
     */
    public function level(): string
    {
        $falling = $this->warning !== null && $this->critical !== null && $this->critical < $this->warning;
        $over = fn(?float $limit): bool => $limit !== null
            && ($falling ? $this->value <= $limit : $this->value >= $limit);

        return match (true) {
            $over($this->critical) => 'critical',
            $over($this->warning)  => 'warning',
            default                => 'ok'
        };
    }

    /**
     * The value as the plan shows values, like "890.5 Mbit"
     */
    public function text(): string
    {
        return trim(Metric::number($this->value) . ' ' . ($this->unit ?? ''));
    }
}
