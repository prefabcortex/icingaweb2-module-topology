<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Suggestion;

use Generator;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Common\Objects;
use ipl\Web\FormElement\SearchSuggestions;

/**
 * Services as host!service, found by the names and display names of both
 */
final readonly class ServiceSuggestion implements Suggestion
{
    public function __construct(private Objects $objects)
    {
    }

    public function find(SearchSuggestions $search): Generator
    {
        $services = $this->objects->restrict(
            Service::on($this->objects->db)
                ->columns(['host.name', 'name'])
                ->filter(ServiceFilter::of((string) $search->getSearchTerm()))
                ->orderBy(['host.name', 'name'])
                ->limit(50)
        );
        foreach ($services as $service) {
            /** @var Host $host */
            $host = $service->host;
            yield ['search' => $host->name . '!' . $service->name];
        }
    }
}
