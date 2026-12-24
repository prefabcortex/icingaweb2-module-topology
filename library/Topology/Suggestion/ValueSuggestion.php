<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Suggestion;

use Generator;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Label\Metric;
use ipl\Stdlib\Filter;
use ipl\Stdlib\Filter\Rule;
use ipl\Web\FormElement\SearchSuggestions;

/**
 * Performance data as host!service for all values of a service and host!service!value for one,
 * the services of the given host first. A term without "!" also finds values by their name.
 */
final readonly class ValueSuggestion implements Suggestion
{
    /**
     * @param bool $single Whether only single values are suggested, not all of a service
     */
    public function __construct(private Objects $objects, private ?string $host, private bool $single = false)
    {
    }

    public function find(SearchSuggestions $search): Generator
    {
        $term = (string) $search->getSearchTerm();
        [, , $valueTerm] = explode('!', $term, 3) + [2 => null];
        $byValue = ! str_contains($term, '!');
        $filter = ServiceFilter::of($term);
        if ($byValue) {
            $filter = Filter::any($filter, Filter::like('state.performance_data', $term));
        }

        $filters = [$filter];
        if ($this->host !== null) {
            array_unshift($filters, Filter::all(Filter::equal('host.name', $this->host), $filter));
        }

        $seen = $search->getExcludeTerms();
        $count = 0;
        foreach ($filters as $filter) {
            foreach ($this->services($filter) as $service) {
                /** @var Host $serviceHost */
                $serviceHost = $service->host;
                $name = "$serviceHost->name!$service->name";
                $labels = array_map(fn(array $row): string => $row[0]->getLabel(), Metric::allOf($service));
                $named = $this->like(
                    $term,
                    $serviceHost->name,
                    $serviceHost->display_name,
                    $service->name,
                    $service->display_name
                ) !== [];
                $labels = match (true) {
                    $valueTerm !== null => $this->like($valueTerm, ...$labels), // Only values were asked for
                    $byValue && ! $named => $this->like($term, ...$labels), // Found by the name of a value
                    $this->single => $labels,
                    default => ['', ...$labels] // The service itself first
                };

                foreach ($labels as $label) {
                    $value = $label === '' ? $name : "$name!$label";
                    if (in_array($value, $seen, true)) {
                        continue;
                    }

                    $seen[] = $value;
                    // Marked with the mouse, the term takes both, without label it would be "undefined"
                    yield ['search' => $value, 'label' => $value];
                    if (++$count === 50) {
                        return;
                    }
                }
            }
        }
    }

    /**
     * Those of the subjects that are like the term, * for anything, case-insensitive. The term is found anywhere.
     *
     * @return list<string>
     */
    private function like(string $term, string ...$subjects): array
    {
        $pattern = '/' . str_replace('\\*', '.*', preg_quote(trim($term, '*'), '/')) . '/i';

        return array_values(array_filter($subjects, fn(string $subject): bool => preg_match($pattern, $subject) === 1));
    }

    /**
     * The services the user may see, with state and host
     *
     * @return Generator<Service>
     */
    private function services(Rule $filter): Generator
    {
        yield from $this->objects->restrict(
            Service::on($this->objects->db)
                ->with(['state', 'host'])
                ->filter($filter)
                ->orderBy(['host.name', 'name'])
                ->limit(50)
        );
    }
}
