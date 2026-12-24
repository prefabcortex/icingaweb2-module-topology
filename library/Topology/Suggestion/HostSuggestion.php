<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Suggestion;

use Generator;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Topology\Common\Objects;
use ipl\Html\Text;
use ipl\Stdlib\Filter;
use ipl\Web\FormElement\SearchSuggestions;

/**
 * Hosts by their names, found by their display names too
 */
final readonly class HostSuggestion implements Suggestion
{
    public function __construct(private Objects $objects)
    {
    }

    public function find(SearchSuggestions $search): Generator
    {
        $term = (string) $search->getSearchTerm();
        $hosts = $this->objects->restrict(
            Host::on($this->objects->db)
                ->columns(['name', 'display_name'])
                ->filter(Filter::any(Filter::like('name', $term), Filter::like('display_name', $term)))
                ->orderBy('display_name')
                ->limit(50)
        );
        foreach ($hosts as $host) {
            // The field takes the name, its display name is only shown beside it
            $shown = $host->display_name === $host->name ? $host->name : "$host->display_name ($host->name)";
            yield ['search' => $host->name, 'details' => Text::create($shown)];
        }
    }
}
