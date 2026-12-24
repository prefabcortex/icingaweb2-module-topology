<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

readonly final class Element
{
    /**
     * @param string $shape How it is drawn, see {@see \Icinga\Module\Topology\Model\Element}
     * @param list<Value> $info Shown above it
     * @param list<Value> $table Shown in its box
     */
    public function __construct(
        public int $id,
        public string $label,
        public ?string $icon,
        public string $shape,
        public ?string $host,
        public bool $showAddress,
        public ?int $group,
        public array $info,
        public array $table,
        public ?Trend $trend
    ) {
    }
}
