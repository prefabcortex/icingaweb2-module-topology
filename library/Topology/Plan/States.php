<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServicestateSummary;
use Icinga\Module\Icingadb\Redis\VolatileStateResults;
use Icinga\Module\Topology\Common\Objects;
use ipl\Orm\Model;
use ipl\Orm\Query;
use ipl\Stdlib\Filter;
use ipl\Stdlib\Filter\Chain;

/**
 * What Icinga knows about the hosts and services in a plan
 */
final readonly class States
{
    /**
     * @param array<string, Host> $hosts by host name
     * @param array<string, ServicestateSummary> $summaries the services of a host, by host name
     * @param array<string, Service> $services by "host!service"
     * @param array<string, non-empty-list<Service>> $problems the services of a host that are not fine, by host name
     * @param bool $worst Whether the worst service of a host that is up colors it
     */
    private function __construct(
        public array $hosts,
        public array $summaries,
        public array $services,
        public array $problems,
        public bool $worst
    ) {
    }

    /**
     * @param bool $worst Whether the worst service of a host that is up colors it
     */
    public static function load(Objects $objects, Plan $plan, bool $worst): self
    {
        $hostFilter = Filter::any();
        foreach ($plan->elements as $element) {
            if ($element->host === null) {
                continue;
            }

            $hostFilter->add(Filter::equal('host.name', $element->host));
        }

        return new self(
            self::hosts($objects, $hostFilter),
            self::summaries($objects, $hostFilter),
            self::services($objects, $plan->services()),
            self::problems($objects, $hostFilter),
            $worst
        );
    }

    /**
     * The services with these names that the user may see, with their state
     *
     * @param list<string> $names Each as "host!service"
     *
     * @return array<string, Service> By "host!service"
     */
    public static function services(Objects $objects, array $names): array
    {
        $filter = Filter::any();
        foreach ($names as $serviceName) {
            [$host, $name] = explode('!', $serviceName, 2) + [1 => ''];
            $filter->add(Filter::all(Filter::equal('host.name', $host), Filter::equal('name', $name)));
        }

        $services = [];
        $query = Service::on($objects->db)->with(['state', 'host', 'host.state']);
        foreach (self::fetch($objects, $query, $filter) as $service) {
            /** @var Host $host */
            $host = $service->host;
            $services[$host->name . '!' . $service->name] = $service;
        }

        return $services;
    }

    /**
     * @return array<string, Host>
     */
    private static function hosts(Objects $objects, Chain $filter): array
    {
        $hosts = [];
        foreach (self::fetch($objects, Host::on($objects->db)->with('state'), $filter) as $host) {
            $hosts[$host->name] = $host;
        }

        return $hosts;
    }

    /**
     * @return array<string, ServicestateSummary>
     */
    private static function summaries(Objects $objects, Chain $filter): array
    {
        if ($filter->isEmpty()) {
            return [];
        }

        /** @var Query<ServicestateSummary> $query */
        $query = ServicestateSummary::on($objects->db)->filter($filter);
        // Not withColumns(): Icinga DB Web sets the columns again for restricted users, and that removes them
        $query->columns([...$query->getColumns(), 'host.name']);
        // One row per host
        $query->getSelectBase()->groupBy(['service_host.id', 'service_host.name']);

        $summaries = [];
        foreach ($objects->restrict($query) as $summary) {
            /** @var Host $host */
            $host = $summary->host;
            $summaries[$host->name] = $summary;
        }

        return $summaries;
    }

    /**
     * The worst first by Icinga's severity: the problems, unhandled first, then those not checked yet
     *
     * @return array<string, non-empty-list<Service>>
     */
    private static function problems(Objects $objects, Chain $filter): array
    {
        if ($filter->isEmpty()) {
            return [];
        }

        $services = [];
        $query = Service::on($objects->db)
            ->with(['state', 'host', 'host.state'])
            ->orderBy('state.severity', 'desc');
        $problems = Filter::all($filter, Filter::greaterThan('state.severity', 0));
        foreach (self::fetch($objects, $query, $problems) as $service) {
            /** @var Host $host */
            $host = $service->host;
            $services[$host->name][] = $service;
        }

        return $services;
    }

    /**
     * @template TModel of Model
     * @param Query<TModel> $query
     *
     * @return iterable<TModel>
     */
    private static function fetch(Objects $objects, Query $query, Chain $filter): iterable
    {
        if ($filter->isEmpty()) {
            return [];
        }

        $query->filter($filter);
        // Current states come from Redis
        // @phpstan-ignore argument.type (VolatileStateResults extends ResultSet without its generic type)
        $query->setResultSetClass(VolatileStateResults::class);

        return $objects->restrict($query);
    }
}
