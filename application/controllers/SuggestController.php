<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Generator;
use Icinga\Module\Icingadb\Common\Database;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Extension\Groups;
use Icinga\Module\Topology\Suggestion\GroupSuggestion;
use Icinga\Module\Topology\Suggestion\HostSuggestion;
use Icinga\Module\Topology\Suggestion\IconSuggestion;
use Icinga\Module\Topology\Suggestion\ServiceSuggestion;
use Icinga\Module\Topology\Suggestion\Suggestion;
use Icinga\Module\Topology\Suggestion\ValueSuggestion;
use ipl\Web\Compat\CompatController;
use ipl\Web\FormElement\SearchSuggestions;

final class SuggestController extends CompatController
{
    use Database;

    /**
     * Only the edit mode asks for suggestions, and they name hosts and services
     */
    public function init(): void
    {
        $this->assertPermission(Access::EDIT_PERMISSION);

        parent::init();
    }

    public function iconAction(): void
    {
        $this->suggest(new IconSuggestion());
    }

    public function hostAction(): void
    {
        $this->suggest(new HostSuggestion(new Objects($this->getDb())));
    }

    public function serviceAction(): void
    {
        $this->suggest(new ServiceSuggestion(new Objects($this->getDb())));
    }

    public function valueAction(): void
    {
        $host = $this->params->get('host');
        $this->suggest(new ValueSuggestion(
            new Objects($this->getDb()),
            is_string($host) && $host !== '' ? $host : null,
            (bool) $this->params->get('single')
        ));
    }

    public function groupAction(): void
    {
        $this->suggest(new GroupSuggestion(
            new Objects($this->getDb()),
            $this->params->get('of') === Groups::SERVICES ? Groups::SERVICES : Groups::HOSTS
        ));
    }

    private function suggest(Suggestion $suggestion): void
    {
        $search = new SearchSuggestions((function () use (&$search, $suggestion): Generator {
            /** @var SearchSuggestions $search Set when the generator runs */
            yield from $suggestion->find($search);
        })());
        $this->getDocument()->addHtml($search->forRequest($this->getServerRequest()));
    }
}
