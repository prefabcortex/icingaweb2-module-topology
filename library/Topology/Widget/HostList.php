<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Tests\Widget\HostListTest;
use Icinga\Util\Json;
use ipl\Html\BaseHtmlElement;
use ipl\Html\Html;
use ipl\I18n\Translation;
use ipl\Web\Widget\Icon;
use ipl\Web\Widget\StateBall;

/**
 * What can be dragged onto the plan to add an element: an empty one, one of each type of the extensions, and the
 * hosts, with a search field and a choice of their host groups. Hosts that are in the plan are grayed out. A whole
 * host group can be dragged as well.
 * @see HostListTest
 */
final class HostList extends BaseHtmlElement
{
    use Translation;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-hosts'];

    /** @var string */
    protected $tag = 'div';

    /**
     * @param iterable<Host> $hosts
     * @param list<string> $used The names of the hosts that have an element in the plan
     * @param array<string, ElementType> $types Those of the extensions, by their names
     * @param array<string, array<string, string>> $groups By the name of a host: the display names of its host
     * groups by their names
     */
    public function __construct(
        private readonly iterable $hosts,
        private readonly array $used,
        private readonly array $types = [],
        private readonly array $groups = []
    ) {
        // A trait property can't get another default here
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $list = Html::tag('ul');
        foreach ($this->sizes() as $group => $hosts) {
            $list->addHtml($this->all((string) $group, $hosts));
        }

        foreach ($this->hosts as $host) {
            /** @var HostState $state */
            $state = $host->state;
            $groups = $this->groups[$host->name] ?? [];
            $list->addHtml(Html::tag(
                'li',
                [
                    'class'       => ['topology-host', in_array($host->name, $this->used, true) ? 'used' : null],
                    'draggable'   => 'true',
                    'data-host'   => $host->name,
                    // hosts.js filters by both
                    'data-search' => mb_strtolower(implode(' ', [
                        $host->display_name,
                        $host->name,
                        ...array_keys($groups),
                        ...array_values($groups)
                    ])),
                    'data-groups' => Json::encode(array_map(strval(...), array_keys($groups)))
                ],
                [
                    // @phpstan-ignore argument.type (The state text is one of those of the ball)
                    new StateBall($state->getStateText()),
                    Html::tag('span', $host->display_name),
                    $host->display_name === $host->name ? null : Html::tag('small', $host->name)
                ]
            ));
        }

        $this->addHtml($this->tool(
            '',
            'plus',
            $this->translate('Empty element'),
            $this->translate('Add empty element here'),
            $this->translate('Drag onto the plan to add an element without host')
        ));
        foreach ($this->types as $name => $type) {
            $this->addHtml($this->tool(
                $name,
                $type->icon,
                // Below the heading "Add" the name is enough, and a name fits no sentence in each language
                $type->label,
                sprintf($this->translate('Add here: %s', 'a type of element'), $type->label),
                $this->translate('Drag onto the plan to add it')
            ));
        }

        $this->add([
            Html::tag('input', [
                'type'        => 'search',
                'placeholder' => $this->translate('Search hosts'),
                'title'       => $this->translate('Search by the name of a host or of one of its host groups')
            ]),
            $this->choice(),
            $list
        ]);
    }

    /**
     * @return array<string, int> How many of the hosts are in each host group, by its name
     */
    private function sizes(): array
    {
        $sizes = [];
        foreach ($this->groups as $of) {
            foreach (array_keys($of) as $group) {
                $sizes[$group] = ($sizes[$group] ?? 0) + 1;
            }
        }

        return $sizes;
    }

    /**
     * All hosts of a host group to drag onto the plan as a group. hosts.js shows it while that host group is chosen.
     */
    private function all(string $group, int $hosts): BaseHtmlElement
    {
        $fits = $hosts <= Objects::MAX_GROUP;

        return Html::tag(
            'li',
            [
                'class'          => ['topology-host', 'topology-all', $fits ? null : 'disabled'],
                'draggable'      => $fits ? 'true' : 'false',
                'data-host'      => '',
                'data-hostgroup' => $group,
                'hidden'         => true,
                'title'          => $fits ? $this->translate(
                    'Drag onto the plan to add a group with an element for each of these hosts'
                ) : null
            ],
            [new Icon('object-group'), Html::tag('span', $fits ? sprintf($this->translatePlural(
                'This host as a group',
                'All %d hosts as a group',
                $hosts
            ), $hosts) : sprintf(
                $this->translate('%d hosts: a group can be added with up to %d'),
                $hosts,
                Objects::MAX_GROUP
            ))]
        );
    }

    /**
     * The host groups of the hosts to show only those of one, none if no host is in a group
     */
    private function choice(): ?BaseHtmlElement
    {
        $groups = [];
        foreach ($this->groups as $of) {
            $groups += $of;
        }

        if ($groups === []) {
            return null;
        }

        asort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        $choice = Html::tag(
            'select',
            ['title' => $this->translate('Show only the hosts of a host group')],
            Html::tag('option', ['value' => ''], $this->translate('All host groups'))
        );
        foreach ($groups as $name => $label) {
            $choice->addHtml(Html::tag('option', ['value' => $name], $label));
        }

        return $choice;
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
