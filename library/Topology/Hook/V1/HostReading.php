<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

/**
 * A host as it is now
 */
final readonly class HostReading
{
    /**
     * @param string $name Its name in Icinga
     * @param string $label Its display name
     * @param string $state Like "up", "down" or "pending"
     * @param bool $handled Whether its problem is handled
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $state,
        public bool $handled = false
    ) {
    }
}
