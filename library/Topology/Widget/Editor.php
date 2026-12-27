<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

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
use ipl\Html\HtmlElement;
use ipl\I18n\Translation;
use ipl\Sql\Connection;
use ipl\Web\Url;
use ipl\Web\Widget\Icon;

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
        $steps = Snapshot::steps($this->db, $this->id);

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
            Html::tag('div', ['class' => 'topology-tools'], [
                Html::tag('h3', $this->translate('Marked')),
                Html::tag('p', $this->translate('Click to mark, Shift and click to mark more.')),
                // One row of icons: the names and keys are in the titles, and in the menu of the right mouse button
                Html::tag('div', ['class' => 'topology-marked'], [
                    $this->action('connect', 'link', $this->translate('Connect'), 'C', $this->translate(
                        'Connect two marked elements or groups, from the one marked first, or disconnect them'
                    ))->addAttributes(['data-disconnect' => $this->translate('Disconnect')]),
                    $this->action('group', 'object-group', $this->translate('Group'), 'G', $this->translate(
                        'Put what is marked, if it is in the same group, into a new group'
                    )),
                    $this->action('ungroup', 'object-ungroup', $this->translate('Ungroup'), 'U', $this->translate(
                        'Dissolve the marked groups: what is in them moves to the group around them'
                    )),
                    $this->action('delete', 'trash', $this->translate('Delete'), 'Del', $this->translate(
                        'Delete what is marked, a group is dissolved'
                    ))
                ]),
                Html::tag('h3', $this->translate('Plan')),
                Html::tag('p', $this->translate(
                    'Each change is saved at once. Undo takes back the last one, a snapshot goes further back.'
                )),
                $this->action('undo', 'rotate-left', $this->translate('Undo'), 'Ctrl+Z', $this->translate(
                    'Take back the last change of this edit session'
                ))->setAttribute('class', ['control-button', 'topology-undo'])
                    ->setAttribute('data-step', (string) $steps['undo']),
                $this->action('redo', 'rotate-right', $this->translate('Redo'), 'Ctrl+Y', $this->translate(
                    'Make the change again that was taken back last'
                ))->setAttribute('class', ['control-button', 'topology-undo'])
                    ->setAttribute('data-step', (string) $steps['redo']),
                Html::tag(
                    'button',
                    ['type' => 'button', 'class' => ['control-button', 'topology-reset']],
                    [new Icon('arrows-rotate'), $this->translate('Reset layout')]
                ),
                (new ModalLink(
                    $this->translate('Snapshots'),
                    Url::fromPath('topology/plan/snapshots', $plan),
                    'clock-rotate-left'
                ))->addAttributes(['class' => 'topology-snapshots']),
                Html::tag('h3', $this->translate('Add')),
                Html::tag('p', $this->translate('Drag one onto the plan, or use the right mouse button there.')),
                new HostList(
                    $listed,
                    array_values(array_filter(
                        array_column($this->plan->elements, 'host'),
                        fn(?string $name): bool => $name !== null
                    )),
                    $this->types,
                    $this->objects->hostGroups(array_map(fn(Host $host): string => $host->name, $listed))
                )
            ]),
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

    /**
     * A button with its key. The JavaScript enables it: marking.js when the change fits what is marked,
     * editor.js when there is something to undo or redo.
     */
    private function action(string $action, string $icon, string $label, string $key, string $title): HtmlElement
    {
        return Html::tag(
            'button',
            [
                'type'        => 'button',
                'class'       => ['control-button', 'topology-action'],
                'data-action' => $action,
                'title'       => sprintf('%s (%s): %s', $label, $key, $title),
                'disabled'    => true
            ],
            [new Icon($icon), Html::tag('span', $label), Html::tag('kbd', $key)]
        );
    }
}
