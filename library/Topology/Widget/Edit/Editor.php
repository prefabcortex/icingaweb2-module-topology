<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget\Edit;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Forms\EditForm;
use Icinga\Module\Topology\Forms\ElementForm;
use Icinga\Module\Topology\Forms\LayoutForm;
use Icinga\Module\Topology\Forms\UndoForm;
use Icinga\Module\Topology\Forms\ViewForm;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Module\Topology\Plan\View;
use ipl\Html\Html;
use ipl\Html\HtmlDocument;
use ipl\I18n\Translation;
use ipl\Sql\Connection;
use ipl\Web\Url;

/**
 * What the edit mode has beside the plan: the hidden forms editor.js sends, the tools and the place for the properties
 */
final class Editor extends HtmlDocument
{
    use Translation;

    /**
     * @param int $id The id of the plan
     * @param array<string, ElementType> $types Those of the extensions, by their names
     */
    public function __construct(
        private readonly Connection $db,
        private readonly Objects $objects,
        private readonly int $id,
        private readonly Plan $plan,
        private readonly View $view,
        private readonly array $types = []
    ) {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $hosts = $this->objects->hosts();
        /** @var list<Host> $listed */
        $listed = iterator_to_array($hosts, false);
        $plan = ['plan' => $this->id];

        $this->addHtml(
            (new LayoutForm($this->db, $this->id))
                ->setAction(Url::fromPath('topology/index/layout', $plan)->getAbsoluteUrl()),
            (new ViewForm($this->db, $this->id))
                ->populate($this->view->toParams())
                ->setAction(Url::fromPath('topology/plan/view', $plan)->getAbsoluteUrl()),
            (new UndoForm($this->db, $this->id))
                ->setAction(Url::fromPath('topology/plan/undo', $plan)->getAbsoluteUrl()),
            (new EditForm($this->db, $this->id))
                ->setAction(Url::fromPath('topology/element/change', $plan)->getAbsoluteUrl()),
            (new ElementForm($this->db, $this->id, $this->objects, $this->types))
                ->setAction(Url::fromPath('topology/element/add', $plan)->getAbsoluteUrl()),
            new Tools(
                $this->id,
                Snapshot::steps($this->db, $this->id),
                $this->types,
                new HostList(
                    $listed,
                    array_values(array_filter(
                        array_column($this->plan->elements, 'host'),
                        fn(?string $name): bool => $name !== null
                    )),
                    $this->objects->hostGroups(array_map(fn(Host $host): string => $host->name, $listed))
                )
            ),
            // Icinga loads the properties into it like a dashlet
            Html::tag(
                'div',
                ['class' => ['container', 'topology-properties'], 'id' => 'topology-properties'],
                Html::tag('p', $this->translate('More than one is marked: mark one to change its properties.'))
            ),
            // The inner edge of each sidebar, sidebar.js widens the sidebar while it is dragged
            Html::tag('div', ['class' => 'topology-grip', 'data-sidebar' => 'tools']),
            Html::tag('div', ['class' => 'topology-grip', 'data-sidebar' => 'properties'])
        );
    }
}
