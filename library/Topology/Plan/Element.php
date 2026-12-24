<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Topology\Hook\V1\ElementType;

final readonly class Element
{
    /**
     * @param string $shape How it is drawn, see the model of the same name
     * @param list<Value> $info Shown above it
     * @param list<Value> $table Shown in its box
     * @param ?string $type Of an extension, see ElementType
     *
     * @see ElementType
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
        public ?Trend $trend,
        public ?string $type = null
    ) {
    }
}
