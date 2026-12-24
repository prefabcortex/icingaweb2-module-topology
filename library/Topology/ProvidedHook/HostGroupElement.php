<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\ProvidedHook;

use Closure;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Field;
use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\HostReading;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Hook\V1\Section;
use Icinga\Module\Topology\Label\HostGroupBoard;
use Icinga\Module\Topology\Label\HostGroupTile;
use Icinga\Module\Topology\Tests\ProvidedHook\HostGroupElementTest;
use ipl\I18n\Translation;
use ipl\Web\Url;

/**
 * A host group of Icinga as an element: one box for many hosts that need no box each. The module adds it the way
 * an extension would, public/js/hostgroup.js draws it.
 *
 * @see HostGroupElementTest
 */
final class HostGroupElement extends ExtensionHook
{
    use Translation;

    /** In the plans it is "topology-hostgroup" */
    public const TYPE = 'hostgroup';

    /** @var Closure(string, array<string, string>): Url */
    private readonly Closure $url;

    /**
     * @param ?Closure(string, array<string, string>): Url $url Makes the links to Icinga DB Web, for the tests
     */
    public function __construct(?Closure $url = null)
    {
        $this->translationDomain = 'topology';
        $this->url = $url ?? Url::fromPath(...);
    }

    public function label(): string
    {
        return $this->translate('Host group');
    }

    /**
     * @return list<ElementType>
     */
    public function types(): array
    {
        return [new ElementType(
            self::TYPE,
            $this->translate('Host group'),
            'layer-group',
            fields: [Field::Label],
            resizable: true
        )];
    }

    /**
     * @return list<string>
     */
    public function scripts(): array
    {
        return ['hostgroup.js'];
    }

    /**
     * @param list<Item> $items
     */
    public function decorate(array $items, Readings $readings): void
    {
        $tiles = [];
        foreach ($items as $item) {
            if (! $this->isOurs($item)) {
                continue;
            }

            $tiles[] = [$item, HostGroupTile::from($item->settings)];
        }

        // One query for all groups
        $names = [];
        foreach ($tiles as [, $tile]) {
            if ($tile->group === null) {
                continue;
            }

            $names[$tile->group] = $tile->group;
        }

        if ($names !== []) {
            $readings->loadHostGroups(...array_values($names));
        }

        foreach ($tiles as [$item, $tile]) {
            $reading = $tile->group === null ? null : $readings->hostGroup($tile->group);
            $down = $this->down($tile, $reading, $readings);
            $item->content([...$this->texts($tile, $reading), ...HostGroupBoard::of($tile, $reading, $down)]);
            if (! $reading instanceof GroupReading) {
                continue;
            }

            $state = HostGroupBoard::state($tile, $reading);
            if ($state !== null) {
                $item->shows(...$state);
            }

            $filter = ['hostgroup.name' => $reading->name];
            $item->opens(($this->url)('icingadb/hosts', $filter));
            $item->action($this->translate('Show hosts'), ($this->url)('icingadb/hosts', $filter), 'server');
            $item->action($this->translate('Show services'), ($this->url)('icingadb/services', $filter), 'gears');
        }
    }

    public function fields(Section $section, Item $item): void
    {
        if (! $this->isOurs($item)) {
            return;
        }

        $tile = HostGroupTile::from($item->settings);
        $section->addHostGroup('group', [
            'label'       => $this->translate('Host group'),
            'value'       => $tile->group,
            'description' => $this->translate('A host group of Icinga, type to search')
        ]);
        $section->add('select', 'list', [
            'label'   => $this->translate('List hosts that are down'),
            'value'   => (string) $tile->list,
            'options' => [
                '0'  => $this->translate('None', 'hosts'),
                '3'  => sprintf($this->translate('Up to %d'), 3),
                '5'  => sprintf($this->translate('Up to %d'), 5),
                '10' => sprintf($this->translate('Up to %d'), 10)
            ]
        ]);
        $section->add('checkbox', 'services', [
            'label'       => $this->translate('Service problems'),
            'value'       => $tile->services ? 'y' : 'n',
            'description' => $this->translate(
                'Show how many services have a problem, and color the frame by them too'
            )
        ]);
        $section->addHint($this->translate('Empty label: the name of the host group. A click opens its hosts.'));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{group?: string, list?: int, services?: false}
     */
    public function settings(array $values, Item $item): array
    {
        return $this->isOurs($item) ? HostGroupTile::from($values)->toArray() : [];
    }

    /**
     * The hosts a tile lists. Asked only if the group has hosts that are down: most have none.
     *
     * @return list<HostReading>
     */
    private function down(HostGroupTile $tile, ?GroupReading $reading, Readings $readings): array
    {
        $down = ($reading->hosts['down'] ?? 0) + ($reading->hosts['down-handled'] ?? 0);

        return $reading instanceof GroupReading && $tile->list > 0 && $down > 0
            ? $readings->hosts($reading->name, true, $tile->list)
            : [];
    }

    /**
     * The words on a tile: the script has no translations
     *
     * @return array{hint?: string, count?: string, servicesLabel?: string}
     */
    private function texts(HostGroupTile $tile, ?GroupReading $reading): array
    {
        if ($tile->group === null) {
            return ['hint' => $this->translate('Choose a host group')];
        }

        if (! $reading instanceof GroupReading) {
            return ['hint' => $this->translate('No such host group, or none of its hosts for you')];
        }

        $total = array_sum($reading->hosts);

        return [
            'count'         => sprintf($this->translatePlural('%d host', '%d hosts', $total), $total),
            'servicesLabel' => $this->translate('Services')
        ];
    }

    private function isOurs(Item $item): bool
    {
        return $item->type === 'topology-' . self::TYPE;
    }
}
