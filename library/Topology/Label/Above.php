<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Topology\Tests\Label\AboveTest;
use JsonSerializable;

/**
 * What is shown above an element: performance data, and why a service is the worst of its host. It keeps the room
 * of its lines, also while there is nothing to show.
 *
 * @see AboveTest
 */
final readonly class Above implements JsonSerializable
{
    /**
     * @param list<Metric> $rows
     */
    public function __construct(
        private int $lines,
        private array $rows = [],
        private ?Stat $stat = null
    ) {
    }

    /**
     * @return array{lines: int, rows?: list<Metric>, stat?: Stat}
     */
    public function jsonSerialize(): array
    {
        return [
            'lines' => $this->lines,
            ...($this->rows === [] ? [] : ['rows' => $this->rows]),
            ...($this->stat instanceof Stat ? ['stat' => $this->stat] : [])
        ];
    }
}
