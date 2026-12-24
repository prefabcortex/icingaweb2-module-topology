<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Topology\Tests\Plan\ValueTest;
use Stringable;

/**
 * Performance data to show: all values of a service as "host!service", or one as "host!service!label".
 * Icinga allows no "!" in names, so all after the second one is the label.
 *
 * @see ValueTest
 */
final readonly class Value implements Stringable
{
    /** Above an element */
    public const INFO = 'info';

    /** How many values and rows go above an element: for one key figure, more make a big plan too loose */
    public const MAX_INFO = 2;

    /** In the box of an element, or at the label of a connection */
    public const TABLE = 'table';

    /** In the trend chart */
    public const TREND = 'trend';

    public function __construct(
        public string $host,
        public string $service,
        public ?string $label = null
    ) {
    }

    /**
     * @return ?self Null if it is not "host!service" or "host!service!label"
     */
    public static function parse(string $text): ?self
    {
        $parts = explode('!', trim($text), 3);
        if (count($parts) < 2 || in_array('', $parts, true)) {
            return null;
        }

        return new self($parts[0], $parts[1], $parts[2] ?? null);
    }

    public function __toString(): string
    {
        return $this->label === null ? $this->service() : "{$this->service()}!$this->label";
    }

    /**
     * The service as "host!service"
     */
    public function service(): string
    {
        return "$this->host!$this->service";
    }

    public function shows(string $label): bool
    {
        return $this->label === null || $this->label === $label;
    }
}
