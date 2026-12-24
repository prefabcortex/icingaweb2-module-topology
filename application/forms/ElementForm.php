<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Model\ElementGroup;
use Icinga\Module\Topology\Model\Layout;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Util\Json;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;
use ipl\Validator\CallbackValidator;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Adds an element where a host or a tool was dropped on the plan, or a group with the hosts of a host group, sent by
 * hosts.js
 */
final class ElementForm extends Form
{
    use CsrfCounterMeasure;

    /** The room each host of a host group gets on the plan */
    private const CELL = ['x' => 240, 'y' => 100];

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-add', 'hidden' => true];

    /** @var array<string, list<Host>> The hosts of the host groups asked for, one more than are added at most */
    private array $members = [];

    /**
     * @param int $plan The plan the user may edit, never taken from what was sent
     * @param Objects $objects The hosts the user may see
     * @param array<string, ElementType> $types Those of the extensions, by their names
     */
    public function __construct(
        private readonly Connection $db,
        private readonly int $plan,
        private readonly Objects $objects,
        private readonly array $types = []
    ) {
    }

    protected function assemble(): void
    {
        $numeric = new CallbackValidator(fn(mixed $value): bool => is_numeric($value));

        // Empty for an element without host
        $this->addElement('hidden', 'host', [
            'validators' => [new CallbackValidator(fn(mixed $value): bool => ! is_string($value)
                || $value === '' || $this->host($value) instanceof Host)]
        ]);
        // The name of a host group to add a group with its hosts, else empty
        $this->addElement('hidden', 'hostgroup', [
            'validators' => [new CallbackValidator(fn(mixed $value): bool => ! is_string($value) || $value === ''
                || in_array(count($this->members($value)), range(1, Objects::MAX_GROUP), true))]
        ]);
        // Empty for an element of the module
        $this->addElement('hidden', 'type', [
            'validators' => [new CallbackValidator(fn(mixed $value): bool => ! is_string($value)
                || $value === '' || isset($this->types[$value]))]
        ]);
        $this->addElement('hidden', 'group', [
            'validators' => [new CallbackValidator(fn(mixed $value): bool => ! is_string($value)
                || $value === '' || (ctype_digit($value) && ElementGroup::on($this->db)->filter(Filter::all(
                    Filter::equal('id', (int) $value),
                    Filter::equal('plan_id', $this->plan)
                ))->execute()->hasResult()))]
        ]);
        $this->addElement('hidden', 'view', ['required' => true, 'validators' => [self::viewValidator()]]);
        $this->addElement('hidden', 'x', ['required' => true, 'validators' => [$numeric]]);
        $this->addElement('hidden', 'y', ['required' => true, 'validators' => [$numeric]]);
        $this->addElement('hidden', 'positions', [
            'validators' => [self::positionsValidator()]
        ]);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $plan = $this->plan;
        $name = $this->value('host');
        $host = $name === '' ? null : $this->host($name);
        $type = $this->nullable('type');
        $hostgroup = $this->value('hostgroup');
        $group = $this->value('group') === '' ? null : (int) $this->value('group');
        $position = ['x' => (float) $this->value('x'), 'y' => (float) $this->value('y')];

        Snapshot::before($this->db, $plan, $this->session());
        $add = function (Connection $db) use ($plan, $host, $type, $hostgroup, $group, $position): void {
            if ($hostgroup !== '') {
                $this->place($db, $plan, $this->addHostGroup($db, $plan, $hostgroup, $group, $position));

                return;
            }

            // An element of an extension starts empty, its extension says what it shows
            $row = $type !== null ? ['type' => $type, 'label' => ''] : [
                'label' => $host instanceof Host ? $host->display_name : $this->translate('New element'),
                'icon'  => $host instanceof Host ? 'server' : 'circle',
                'host'  => $host?->name
            ];
            $db->insert('element', ['plan_id' => $plan, 'group_id' => $group, ...$row]);
            $this->place($db, $plan, ['element:' . (int) $db->lastInsertId('element_id_seq') => $position]);
        };
        $this->db->transaction($add);
    }

    /**
     * Adds a group with an element for each host of a host group, in rows around a point
     *
     * @param ?int $parent The group it goes into
     * @param array{x: float, y: float} $middle
     *
     * @return array<string, array{x: float, y: float}> Where the elements go, by their ids in the plan
     */
    private function addHostGroup(Connection $db, int $plan, string $name, ?int $parent, array $middle): array
    {
        $hosts = $this->members($name);
        $label = $this->objects->hostGroups([$hosts[0]->name])[$hosts[0]->name][$name] ?? $name;
        $db->insert('element_group', ['plan_id' => $plan, 'parent_id' => $parent, 'label' => $label]);
        $group = (int) $db->lastInsertId('element_group_id_seq');

        // About as many rows as columns
        $columns = (int) ceil(sqrt(count($hosts)));
        $rows = (int) ceil(count($hosts) / $columns);
        $positions = [];
        foreach ($hosts as $index => $host) {
            $db->insert('element', [
                'plan_id'  => $plan,
                'group_id' => $group,
                'label'    => $host->display_name,
                'icon'     => 'server',
                'host'     => $host->name
            ]);
            $positions['element:' . (int) $db->lastInsertId('element_id_seq')] = [
                'x' => $middle['x'] + ($index % $columns - ($columns - 1) / 2) * self::CELL['x'],
                'y' => $middle['y'] + (intdiv($index, $columns) - ($rows - 1) / 2) * self::CELL['y']
            ];
        }

        return $positions;
    }

    /**
     * Saves where new elements are in the view they were added in. Other views lay them out themselves. A view
     * without layout gets one, with the others where they are.
     *
     * @param array<string, array{x: float, y: float}> $added
     */
    private function place(Connection $db, int $plan, array $added): void
    {
        $view = $this->value('view');
        $others = $this->value('positions');
        $layout = Layout::on($db)
            ->filter(Filter::all(Filter::equal('plan_id', $plan), Filter::equal('view', $view)))
            ->first();
        $positions = Json::decode($layout->positions ?? ($others === '' ? '{}' : $others), true);
        if (! is_array($positions)) {
            $positions = [];
        }

        $db->delete('layout', ['plan_id = ?' => $plan, 'view = ?' => $view]);
        $db->insert('layout', [
            'plan_id'   => $plan,
            'view'      => $view,
            'positions' => Json::encode([...$positions, ...$added])
        ]);
    }

    private function host(string $name): ?Host
    {
        return $this->objects->hosts()->filter(Filter::equal('name', $name))->first();
    }

    /**
     * @return list<Host> The hosts of a host group the user may see, one more than are added at most
     */
    private function members(string $hostgroup): array
    {
        return $this->members[$hostgroup] ??= $this->objects->hostsOf($hostgroup, Objects::MAX_GROUP + 1);
    }
}
