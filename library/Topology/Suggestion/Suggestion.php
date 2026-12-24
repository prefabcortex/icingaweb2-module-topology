<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Suggestion;

use Generator;
use ipl\Web\FormElement\SearchSuggestions;

/**
 * Finds what a field suggests while typing
 */
interface Suggestion
{
    /**
     * @param SearchSuggestions $search What was typed
     *
     * @return Generator<array<string, mixed>> The rows as {@see SearchSuggestions} takes them
     */
    public function find(SearchSuggestions $search): Generator;
}
