<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Extension;

use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\HostReading;
use Icinga\Module\Topology\Hook\V1\Reading;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Label\Metric;
use Icinga\Module\Topology\Plan\States;
use Icinga\Module\Topology\Plan\Value;

/**
 * Reads from the services the plan has loaded already, and asks Icinga DB for the others and for the groups. The tabs
 * and the plan share one, so both show the same and no value or group is asked for twice.
 */
final class IcingaReadings implements Readings
{
    private readonly Groups $groups;

    /** @var array<string, ?Service> By "host!service", null for one the user may not see or that is gone */
    private array $services = [];

    public function __construct(private readonly Objects $objects)
    {
        $this->groups = new Groups($objects);
    }

    /**
     * @param array<string, Service> $services Those the plan has loaded, by "host!service"
     */
    public function add(array $services): void
    {
        $this->services += $services;
    }

    public function load(string ...$names): void
    {
        $missing = [];
        foreach ($names as $name) {
            $service = Value::parse($name)?->service();
            if ($service === null || array_key_exists($service, $this->services)) {
                continue;
            }

            $missing[$service] = null;
        }

        if ($missing === []) {
            return;
        }

        $this->services = [...$this->services, ...$missing, ...States::services(
            $this->objects,
            array_keys($missing)
        )];
    }

    public function get(string $name): ?Reading
    {
        $value = Value::parse($name);
        $service = $value instanceof Value && $value->label !== null ? $this->service($value->service()) : null;
        foreach ($service instanceof Service ? Metric::allOf($service) : [] as [$perfdata]) {
            if ($perfdata->getLabel() !== $value?->label) {
                continue;
            }

            [$label, $unit] = Metric::named($perfdata->getLabel(), $perfdata->getUnit());

            return new Reading(
                (float) $perfdata->getValue(),
                $this->number($perfdata->getMaximumValue()),
                $this->number($perfdata->getMinimumValue()),
                $unit,
                $this->number($perfdata->getWarningThreshold()->getMax()),
                $this->number($perfdata->getCriticalThreshold()->getMax()),
                $label
            );
        }

        return null;
    }

    public function state(string $service): ?string
    {
        /** @var ?ServiceState $state */
        $state = $this->service($service)?->state;

        return $state?->getStateText();
    }

    public function loadHostGroups(string ...$names): void
    {
        $this->groups->load(Groups::HOSTS, array_values($names));
    }

    public function hostGroup(string $name): ?GroupReading
    {
        return $this->groups->get(Groups::HOSTS, $name);
    }

    public function loadServiceGroups(string ...$names): void
    {
        $this->groups->load(Groups::SERVICES, array_values($names));
    }

    public function serviceGroup(string $name): ?GroupReading
    {
        return $this->groups->get(Groups::SERVICES, $name);
    }

    /**
     * @return list<HostReading>
     */
    public function hosts(string $group, bool $problems = false, int $limit = 10): array
    {
        return $this->groups->hosts($group, $problems, $limit);
    }

    private function service(string $name): ?Service
    {
        $this->load($name);

        return $this->services[$name] ?? null;
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
