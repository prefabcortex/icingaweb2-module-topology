<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Suggestion;

use Generator;
use Icinga\Module\Icingadb\Model\Hostgroupsummary;
use Icinga\Module\Icingadb\Model\ServicegroupSummary;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Extension\Groups;
use ipl\Html\Text;
use ipl\Stdlib\Filter;
use ipl\Web\FormElement\SearchSuggestions;

/**
 * Host groups or service groups by their names, those the user may see something of
 */
final readonly class GroupSuggestion implements Suggestion
{
    /**
     * @param Groups::HOSTS|Groups::SERVICES $kind
     */
    public function __construct(private Objects $objects, private string $kind)
    {
    }

    public function find(SearchSuggestions $search): Generator
    {
        $term = trim((string) $search->getSearchTerm(), " *\t");
        $like = '*' . $term . '*';
        $query = $this->kind === Groups::SERVICES
            ? ServicegroupSummary::on($this->objects->db)
            : Hostgroupsummary::on($this->objects->db);
        // Each part of the summary counts on its own, so each is filtered, as Icinga DB Web does it
        $table = $this->kind === Groups::SERVICES ? 'servicegroup' : 'hostgroup';
        foreach ($query->getUnions() as $part) {
            $part->filter(Filter::any(Filter::like("$table.name", $like), Filter::like("$table.display_name", $like)));
        }

        $query->orderBy('display_name')->limit(50);
        foreach ($this->objects->restrict($query) as $group) {
            if (! $group instanceof Hostgroupsummary && ! $group instanceof ServicegroupSummary) {
                continue;
            }

            // The field takes the name, as Icinga knows the group. Its display name is only shown beside it.
            $shown = $group->display_name === $group->name ? $group->name : "$group->display_name ($group->name)";
            yield ['search' => $group->name, 'details' => Text::create($shown)];
        }
    }
}
