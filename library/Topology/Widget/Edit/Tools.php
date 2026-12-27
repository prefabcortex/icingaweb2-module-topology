<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget\Edit;

use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Widget\ModalLink;
use ipl\Html\BaseHtmlElement;
use ipl\Html\Html;
use ipl\I18n\Translation;
use ipl\Web\Url;
use ipl\Web\Widget\Icon;

/**
 * The tools of the edit mode on the left of the plan, in sections: what can be done with what is marked and with the
 * plan, and what can be dragged onto the plan to add an element
 */
final class Tools extends BaseHtmlElement
{
    use Translation;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-tools'];

    /** @var string */
    protected $tag = 'div';

    /**
     * @param int $id The id of the plan
     * @param array{undo: int, redo: int} $steps The newest steps to undo and to redo, see Snapshot::steps()
     * @param array<string, ElementType> $types Those of the extensions, by their names
     */
    public function __construct(
        private readonly int $id,
        private readonly array $steps,
        private readonly array $types,
        private readonly HostList $hosts
    ) {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $this->addHtml(
            new ToolsSection(
                'marked',
                $this->translate('Marked'),
                false,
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
                ])
            ),
            // Folded: it is rarely needed, and the keys undo and redo
            new ToolsSection(
                'plan',
                $this->translate('Plan'),
                true,
                Html::tag('p', $this->translate(
                    'Each change is saved at once. Undo takes back the last one, a snapshot goes further back.'
                )),
                $this->action('undo', 'rotate-left', $this->translate('Undo'), 'Ctrl+Z', $this->translate(
                    'Take back the last change of this edit session'
                ))->setAttribute('class', ['control-button', 'topology-undo'])
                    ->setAttribute('data-step', (string) $this->steps['undo']),
                $this->action('redo', 'rotate-right', $this->translate('Redo'), 'Ctrl+Y', $this->translate(
                    'Make the change again that was taken back last'
                ))->setAttribute('class', ['control-button', 'topology-undo'])
                    ->setAttribute('data-step', (string) $this->steps['redo']),
                Html::tag(
                    'button',
                    ['type' => 'button', 'class' => ['control-button', 'topology-reset']],
                    [new Icon('arrows-rotate'), $this->translate('Reset layout')]
                ),
                (new ModalLink(
                    $this->translate('Snapshots'),
                    Url::fromPath('topology/plan/snapshots', ['plan' => $this->id]),
                    'clock-rotate-left'
                ))->addAttributes(['class' => 'topology-snapshots'])
            ),
            new ToolsSection(
                'add',
                $this->translate('Add'),
                false,
                Html::tag('p', $this->translate('Drag one onto the plan, or use the right mouse button there.')),
                Html::tag('div', ['class' => 'topology-add'], $this->addable())
            ),
            new ToolsSection('hosts', $this->translate('Hosts'), false, $this->hosts)
        );
    }

    /**
     * What can be dragged onto the plan that is no host: an empty element and one of each type of the extensions
     *
     * @return list<BaseHtmlElement>
     */
    private function addable(): array
    {
        $tools = [$this->tool(
            '',
            'plus',
            $this->translate('Empty element'),
            $this->translate('Add empty element here'),
            $this->translate('Drag onto the plan to add an element without host')
        )];
        foreach ($this->types as $name => $type) {
            $tools[] = $this->tool(
                $name,
                $type->icon,
                // Below the heading "Add" the name is enough, and a name fits no sentence in each language
                $type->label,
                sprintf($this->translate('Add here: %s', 'a type of element'), $type->label),
                $this->translate('Drag onto the plan to add it')
            );
        }

        return $tools;
    }

    /**
     * A button with its key. The JavaScript enables it: marking.js when the change fits what is marked,
     * editor.js when there is something to undo or redo.
     */
    private function action(string $action, string $icon, string $label, string $key, string $title): BaseHtmlElement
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

    /**
     * Something to drag onto the plan that is no host. The menu of the right mouse button adds it where the mouse is.
     *
     * @param string $type Of an extension, empty for an element of the module
     * @param string $here The entry of the menu
     */
    private function tool(string $type, string $icon, string $label, string $here, string $title): BaseHtmlElement
    {
        return Html::tag(
            'div',
            [
                'class'     => ['topology-host', 'topology-tool'],
                'draggable' => 'true',
                'data-host' => '',
                'data-type' => $type,
                'data-here' => $here,
                'title'     => $title
            ],
            [new Icon($icon), $label]
        );
    }
}
