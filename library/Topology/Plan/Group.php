<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

final readonly class Group
{
    public function __construct(
        public int $id,
        public string $label,
        public ?string $icon,
        public ?int $parent
    ) {
    }
}
