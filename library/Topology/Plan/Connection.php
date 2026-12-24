<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

final readonly class Connection
{
    /**
     * @param ?string $service Its state colors the line, as "host!service"
     * @param list<Value> $table Shown at its label
     */
    public function __construct(
        public int $id,
        public Element|Group $from,
        public Element|Group $to,
        public string $label,
        public ?string $service,
        public array $table,
        public ?Trend $trend
    ) {
    }
}
