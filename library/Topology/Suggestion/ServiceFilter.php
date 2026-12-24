<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Suggestion;

use ipl\Stdlib\Filter;
use ipl\Stdlib\Filter\Chain;
use ipl\Stdlib\Filter\Condition;
use ipl\Stdlib\Filter\Rule;

/**
 * What was typed as a filter for services
 */
final class ServiceFilter
{
    /**
     * Services by the names and display names of host and service. The term comes as *text*, "host!service" searches
     * both, the value after a second "!" is left to the caller.
     */
    public static function of(string $term): Rule
    {
        $like = fn(string $term, string ...$columns): Chain => Filter::any(
            ...array_map(fn(string $column): Condition => Filter::like($column, $term), $columns)
        );
        [$hostTerm, $serviceTerm] = explode('!', $term, 3) + [1 => null];

        return $serviceTerm === null
            ? $like($term, 'host.name', 'host.display_name', 'name', 'display_name')
            : Filter::all(
                $like($hostTerm . '*', 'host.name', 'host.display_name'),
                $like('*' . trim($serviceTerm, '*') . '*', 'name', 'display_name')
            );
    }
}
