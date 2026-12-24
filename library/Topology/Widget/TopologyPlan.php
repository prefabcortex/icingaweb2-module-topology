<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use Icinga\Module\Icingadb\Common\HostStates;
use Icinga\Module\Icingadb\Common\ServiceStates;
use Icinga\Module\Topology\Graph\Graph;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Hook\V1\Action;
use Icinga\Module\Topology\Plan\View;
use Icinga\Util\Json;
use ipl\Html\BaseHtmlElement;
use ipl\I18n\Translation;
use ipl\Web\Url;

/**
 * The plan as Cytoscape elements for topology.js. It sends only data, the JavaScript draws all of it.
 */
final class TopologyPlan extends BaseHtmlElement
{
    use Translation;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-plan', 'data-base-target' => '_next'];

    /** @var string */
    protected $tag = 'div';

    /**
     * @param array<string, GraphItem> $items What is drawn, see Graph
     * @param array<string, string> $layouts Positions as JSON, by view
     * @param View $view How the plan is shown now
     * @param View $saved How it is shown without parameters
     * @param list<Action> $actions What the extensions add to the menu of the plan
     * @param list<string> $scripts The scripts of the extensions, by their names for require()
     * @param list<string> $buttons The buttons of the extensions that are on, by their parameters in the URL
     * @param array<string, object> $contents What the extensions give their scripts for the plan, by module
     *
     * @see Graph
     */
    public function __construct(
        private readonly int $id,
        private readonly string $name,
        private readonly array $items,
        private readonly array $layouts,
        private readonly View $view,
        private readonly View $saved,
        private readonly bool $edit,
        private readonly array $actions = [],
        private readonly array $scripts = [],
        private readonly array $buttons = [],
        private readonly array $contents = []
    ) {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $this->addAttributes([
            // All of it is drawn on a canvas
            'role'                  => 'img',
            'aria-label'            => $this->name,
            'data-plan'             => (string) $this->id,
            'data-name'             => $this->name,
            'data-lines'            => $this->view->lines,
            'data-direction'        => $this->view->direction,
            'data-focus'            => $this->view->focus ? 'problems' : null,
            'data-highlight'        => $this->view->highlight ? 'hover' : null,
            'data-edit'             => $this->edit ? 'edit' : null,
            'data-collapse'         => implode(',', $this->view->collapse),
            'data-collapse-default' => implode(',', $this->saved->collapse),
            'data-properties'       => $this->edit ? $this->properties() : null,
            'data-failed'           => $this->edit ? $this->translate('The change was not saved') : null,
            'data-undrawn'          => $this->translate('The plan cannot be drawn, see the log of the browser'),
            'data-words'            => Json::encode($this->words()),
            'data-actions'          => $this->actions === [] ? null : Json::encode($this->actions),
            'data-scripts'          => $this->scripts === [] ? null : Json::encode($this->scripts),
            'data-buttons'          => $this->buttons === [] ? null : Json::encode($this->buttons),
            'data-contents'         => $this->contents === [] ? null : Json::encode($this->contents),
            'data-elements'         => Json::encode(array_values($this->items)),
            'data-layouts'          => Json::encode($this->layouts, JSON_FORCE_OBJECT)
        ]);
    }

    /**
     * The states in the words of Icinga DB Web, and what else a tooltip says
     *
     * @return array<string, string>
     */
    private function words(): array
    {
        $words = [];
        foreach ([HostStates::UP, HostStates::DOWN, HostStates::PENDING, null] as $state) {
            $words[HostStates::text($state)] = HostStates::translated($state);
        }

        foreach (
            [ServiceStates::OK, ServiceStates::WARNING, ServiceStates::CRITICAL, ServiceStates::UNKNOWN] as $state
        ) {
            $words[ServiceStates::text($state)] = ServiceStates::translated($state);
        }

        return [
            ...$words,
            'unreachable' => $this->translate('unreachable'),
            'handled'     => $this->translate('handled'),
            'more'        => $this->translate('+%d more'),
            'refused'     => $this->translate('That did not work. The plan may have changed since it was loaded.')
        ];
    }

    /**
     * Where the properties of what is marked are, by its type
     */
    private function properties(): string
    {
        $urls = [];
        foreach (['element', 'connection', 'group', 'plan'] as $type) {
            $urls[$type] = Url::fromPath("topology/$type/edit", ['plan' => $this->id])->getAbsoluteUrl();
        }

        return Json::encode($urls);
    }
}
