<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Module\Topology\Tests\Hook\GroupReadingTest;

/**
 * The hosts and services of a host group or service group as they are now, counted by their state. Only what the
 * user may see is counted.
 *
 * @see GroupReadingTest
 */
final readonly class GroupReading
{
    /** The states of hosts and of services, each from the worst to the best, the handled ones apart */
    public const HOSTS = ['down', 'down-handled', 'pending', 'up'];

    public const SERVICES = [
        'critical', 'critical-handled', 'unknown', 'unknown-handled', 'warning', 'warning-handled', 'pending', 'ok'
    ];

    /** What counts as the worst state: a problem nobody handles, then the handled ones, then what is not checked */
    private const WORST = [
        'down', 'critical', 'unknown', 'warning',
        'down-handled', 'critical-handled', 'unknown-handled', 'warning-handled',
        'pending'
    ];

    /**
     * @param string $name Its name in Icinga
     * @param string $label Its display name
     * @param array<string, int> $hosts How many hosts are in each state of {@see HOSTS}. Empty for a service group.
     * @param array<string, int> $services How many services are in each state of {@see SERVICES}
     */
    public function __construct(
        public string $name,
        public string $label,
        public array $hosts,
        public array $services
    ) {
    }

    /**
     * How many hosts it has, of a service group how many services
     */
    public function total(): int
    {
        return array_sum($this->hosts === [] ? $this->services : $this->hosts);
    }

    /**
     * The worst state in it, as the plan colors states: of its hosts and of their services
     *
     * @return ?string Like "down", "critical-handled" or "up". Null if it is empty.
     */
    public function worst(): ?string
    {
        $counts = [...$this->services, ...$this->hosts];
        foreach (self::WORST as $state) {
            if (($counts[$state] ?? 0) > 0) {
                return $state;
            }
        }

        return match (true) {
            ($this->hosts['up'] ?? 0) > 0    => 'up',
            ($this->services['ok'] ?? 0) > 0 => 'ok',
            default                          => null
        };
    }
}
