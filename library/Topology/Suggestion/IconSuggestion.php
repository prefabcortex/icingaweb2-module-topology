<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Suggestion;

use Generator;
use Icinga\Module\Topology\Common\Icons;
use ipl\Html\HtmlDocument;
use ipl\Html\Text;
use ipl\Web\FormElement\SearchSuggestions;
use ipl\Web\Widget\Icon;

/**
 * Icons by their name and search terms
 */
final class IconSuggestion implements Suggestion
{
    public function find(SearchSuggestions $search): Generator
    {
        $byName = [];
        $byTerm = [];
        foreach (Icons::all() as $name => $terms) {
            $name = (string) $name;
            if ($search->matchSearch($name)) {
                $byName[] = $name;
            } elseif (array_filter($terms, $search->matchSearch(...)) !== []) {
                $byTerm[] = $name;
            }
        }

        // Names that start with the search first, e.g. shield before building-shield
        $term = (string) $search->getOriginalSearchValue();
        usort($byName, fn(string $a, string $b): int => str_starts_with($b, $term) <=> str_starts_with($a, $term));
        foreach (array_slice([...$byName, ...$byTerm], 0, 50) as $name) {
            $details = (new HtmlDocument())->addHtml(new Icon($name), Text::create($name));
            yield ['search' => $name, 'details' => $details];
        }
    }
}
