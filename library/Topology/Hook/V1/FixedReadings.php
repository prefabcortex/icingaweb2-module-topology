<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

/**
 * Readings that are given instead of looked up, for the tests of an extension
 */
final class FixedReadings implements Readings
{
    /** @var list<string> */
    private array $loaded = [];

    /**
     * @param array<string, Reading> $values By "host!service!value"
     * @param array<string, string> $states By "host!service"
     * @param array<string, GroupReading> $hostGroups By their names
     * @param array<string, GroupReading> $serviceGroups By their names
     * @param array<string, list<HostReading>> $hosts By the name of their host group
     */
    public function __construct(
        private readonly array $values = [],
        private readonly array $states = [],
        private readonly array $hostGroups = [],
        private readonly array $serviceGroups = [],
        private readonly array $hosts = []
    ) {
    }

    /**
     * @return list<string> What was asked for with the load methods, in order
     */
    public function loaded(): array
    {
        return $this->loaded;
    }

    public function load(string ...$names): void
    {
        $this->loaded = [...$this->loaded, ...array_values($names)];
    }

    public function get(string $name): ?Reading
    {
        return $this->values[$name] ?? null;
    }

    public function state(string $service): ?string
    {
        return $this->states[$service] ?? null;
    }

    public function loadHostGroups(string ...$names): void
    {
        $this->loaded = [...$this->loaded, ...array_values($names)];
    }

    public function hostGroup(string $name): ?GroupReading
    {
        return $this->hostGroups[$name] ?? null;
    }

    public function loadServiceGroups(string ...$names): void
    {
        $this->loaded = [...$this->loaded, ...array_values($names)];
    }

    public function serviceGroup(string $name): ?GroupReading
    {
        return $this->serviceGroups[$name] ?? null;
    }

    /**
     * @return list<HostReading>
     */
    public function hosts(string $group, bool $problems = false, int $limit = 10): array
    {
        $hosts = array_filter(
            $this->hosts[$group] ?? [],
            fn(HostReading $host): bool => ! $problems || $host->state !== 'up'
        );

        return array_slice(array_values($hosts), 0, max(1, $limit));
    }
}
