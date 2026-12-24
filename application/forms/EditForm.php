<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Model\Layout;
use Icinga\Module\Topology\Plan\Connection as PlanConnection;
use Icinga\Module\Topology\Plan\Element;
use Icinga\Module\Topology\Plan\Group;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\Rules;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Util\Json;
use Icinga\Web\Notification;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;
use ipl\Validator\CallbackValidator;
use ipl\Validator\InArrayValidator;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Connects, groups, moves or deletes what is marked in the edit mode, sent by editor.js
 *
 * The marked ones are ids like "element:3", "group:2" and "connection:5", in the order they were marked.
 */
final class EditForm extends Form
{
    use CsrfCounterMeasure;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-edit', 'hidden' => true];

    /**
     * @param int $plan The plan the user may edit, never taken from what was sent
     */
    public function __construct(private readonly Connection $db, private readonly int $plan)
    {
    }

    protected function assemble(): void
    {
        $this->addElement('hidden', 'change', [
            'required'   => true,
            'validators' => [new InArrayValidator([
                'haystack' => ['connect', 'group', 'ungroup', 'move', 'delete'],
                'strict'   => true
            ])]
        ]);
        $this->addElement('hidden', 'ids', [
            'required'   => true,
            'validators' => [new CallbackValidator(fn(): bool => $this->marked() !== null)]
        ]);
        // The group to move to, none for outside of all groups
        $this->addElement('hidden', 'group');
        $this->addElement('hidden', 'view', ['required' => true, 'validators' => [self::viewValidator()]]);
        $this->addElement('hidden', 'positions', [
            'required'   => true,
            'validators' => [self::positionsValidator()]
        ]);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $marked = $this->marked();
        if ($marked === null) {
            return;
        }

        [$content, $ids] = $marked;
        if ($this->nests($content, $ids)) {
            // Shown when the plan loads again
            Notification::warning($this->translate('A group cannot be connected to what is in it'));

            return;
        }

        $plan = $this->plan;
        Snapshot::before($this->db, $plan, $this->session());
        $this->db->transaction(function (Connection $db) use ($content, $ids, $plan): void {
            $gone = [];
            switch ($this->value('change')) {
                case 'connect':
                    $db->insert('connection', [
                        'plan_id' => $plan,
                        ...$this->end('from', $ids[0]),
                        ...$this->end('to', $ids[1])
                    ]);
                    break;
                case 'group':
                    $db->insert('element_group', [
                        'plan_id'   => $plan,
                        'parent_id' => $this->parent($content, $ids[0]),
                        'label'     => $this->translate('New group')
                    ]);
                    $this->move($db, $plan, $ids, (int) $db->lastInsertId('element_group_id_seq'));
                    break;
                case 'ungroup':
                    $gone = $this->delete($db, $content, $plan, array_values(array_filter(
                        $ids,
                        fn(array $id): bool => $id[0] === 'group'
                    )));
                    break;
                case 'move':
                    $this->move($db, $plan, $ids, $this->target());
                    break;
                default:
                    $gone = $this->delete($db, $content, $plan, $ids);
            }

            // After a move, the view is laid out as dropped
            $this->store(
                $db,
                $plan,
                $this->value('view'),
                $this->decode($this->value('positions')),
                $gone,
                $this->value('change') === 'move'
            );
        });
    }

    /**
     * What is marked as [type, id] if it is all in the plan and the change can be done with it
     *
     * @return ?array{Plan, list<array{string, int}>}
     */
    private function marked(): ?array
    {
        $json = $this->getPopulatedValue('ids');
        $names = is_string($json) ? json_decode($json, true) : null;
        if (
            ! is_array($names) || $names === [] || ! array_is_list($names)
            || count($names) !== count(array_unique($names, SORT_REGULAR))
        ) {
            return null;
        }

        $content = Plan::load($this->db, $this->plan);
        $known = [
            'element'    => array_keys($content->elements),
            'group'      => array_keys($content->groups),
            'connection' => array_column($content->connections, 'id')
        ];
        $ids = [];
        foreach ($names as $name) {
            if (
                ! is_string($name) || preg_match('/^(element|group|connection):(\d+)$/', $name, $match) !== 1
                || ! in_array((int) $match[2], $known[$match[1]], true)
            ) {
                return null;
            }

            $ids[] = [$match[1], (int) $match[2]];
        }

        $ends = array_filter($ids, fn(array $id): bool => $id[0] !== 'connection');
        $valid = match ($this->getPopulatedValue('change')) {
            'connect' => count($ids) === 2 && count($ends) === 2 && ! Rules::connected(
                array_map($this->ends(...), $content->connections),
                $ids
            ),
            'group' => count($ends) === count($ids) && count(array_unique(array_map(
                fn(array $id): ?int => $this->parent($content, $id),
                $ids
            ), SORT_REGULAR)) === 1,
            'ungroup' => in_array('group', array_column($ids, 0), true),
            'move' => count($ends) === count($ids) && Rules::movable(
                array_map(fn(Group $group): ?int => $group->parent, $content->groups),
                $this->target(),
                $ids
            ),
            'delete' => true,
            default => false
        };

        return $valid ? [$content, $ids] : null;
    }

    /**
     * Whether the change would connect a group to what is in it, that line could not be seen
     *
     * @param list<array{string, int}> $ids
     */
    private function nests(Plan $content, array $ids): bool
    {
        $connects = $this->value('change') === 'connect';
        $parents = array_map(fn(Group $group): ?int => $group->parent, $content->groups);
        // The group something gets into, or is in when it is connected
        $group = fn(array $id): ?int => match (true) {
            $connects => $this->parent($content, $id),
            in_array($id, $ids, true), Rules::inside($parents, $this->parent($content, $id), $ids) => $this->target(),
            default => null
        };
        foreach ($connects ? [$ids] : array_map($this->ends(...), $content->connections) as $ends) {
            foreach ($ends as $id) {
                if (Rules::inside($parents, $group($id), $ends)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The group to move to, none for outside of all groups
     */
    private function target(): ?int
    {
        $group = $this->getPopulatedValue('group');

        // A value that is no number becomes 0, which is no group
        return is_scalar($group) && $group !== '' ? (int) $group : null;
    }

    /**
     * @return array{array{string, int}, array{string, int}}
     */
    private function ends(PlanConnection $connection): array
    {
        return [$this->idOf($connection->from), $this->idOf($connection->to)];
    }

    /**
     * @return array{string, int}
     */
    private function idOf(Element|Group $end): array
    {
        return [$end instanceof Group ? 'group' : 'element', $end->id];
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $json): array
    {
        $positions = Json::decode($json, true);

        return is_array($positions) ? $positions : [];
    }

    /**
     * The group an element or group is in
     *
     * @param array{string, int} $id
     */
    private function parent(Plan $content, array $id): ?int
    {
        return $id[0] === 'element' ? $content->elements[$id[1]]->group : $content->groups[$id[1]]->parent;
    }

    /**
     * The column of one end of a connection
     *
     * @param array{string, int} $id
     *
     * @return array<string, int>
     */
    private function end(string $side, array $id): array
    {
        return [$id[0] === 'group' ? "{$side}_group_id" : "{$side}_id" => $id[1]];
    }

    /**
     * Elements and groups into a group, or out of all groups if there is none
     *
     * @param list<array{string, int}> $ids
     */
    private function move(Connection $db, int $plan, array $ids, ?int $group): void
    {
        $columns = ['element' => ['element', 'group_id'], 'group' => ['element_group', 'parent_id']];
        foreach ($columns as $type => [$table, $column]) {
            $members = array_column(array_filter($ids, fn(array $id): bool => $id[0] === $type), 1);
            if ($members === []) {
                continue;
            }

            $db->update($table, [$column => $group], ['plan_id = ?' => $plan, 'id IN (?)' => $members]);
        }
    }

    /**
     * Deletes elements and connections, dissolves groups: what is in one moves to the group around it
     *
     * @param list<array{string, int}> $ids
     *
     * @return list<string> The ids of what has no place anymore
     */
    private function delete(Connection $db, Plan $content, int $plan, array $ids): array
    {
        $of = fn(string $type): array => array_column(array_filter($ids, fn(array $id): bool => $id[0] === $type), 1);
        $elements = $of('element');
        $groups = $of('group');
        $connections = $of('connection');

        foreach ($groups as $group) {
            // Not into a group that is dissolved as well
            $parent = $content->groups[$group]->parent;
            while (in_array($parent, $groups, true)) {
                $parent = $content->groups[$parent]->parent;
            }

            $db->update('element', ['group_id' => $parent], ['group_id = ?' => $group]);
            $db->update('element_group', ['parent_id' => $parent], ['parent_id = ?' => $group]);
        }

        // Connections of what is deleted go with it by the schema, their ids are needed for the layouts
        foreach ($content->connections as $connection) {
            foreach ([$connection->from, $connection->to] as $end) {
                if (! in_array($end->id, $end instanceof Group ? $groups : $elements, true)) {
                    continue;
                }

                $connections[] = $connection->id;
            }
        }

        $deleted = ['connection' => $connections, 'element' => $elements, 'element_group' => $groups];
        foreach ($deleted as $table => $gone) {
            if ($gone === []) {
                continue;
            }

            $db->delete($table, ['plan_id = ?' => $plan, 'id IN (?)' => array_unique($gone)]);
        }

        return [
            ...array_map(fn(int $id): string => "element:$id", $elements),
            ...array_map(fn(int $id): string => "connection:$id", array_unique($connections))
        ];
    }

    /**
     * Saves the positions of the view if it has no layout yet or if asked to replace it. Removes those that are
     * gone from the layouts of all views.
     *
     * @param array<mixed> $positions
     * @param list<string> $gone
     */
    private function store(Connection $db, int $plan, string $view, array $positions, array $gone, bool $replace): void
    {
        $layouts = [];
        foreach (Layout::on($db)->filter(Filter::equal('plan_id', $plan)) as $row) {
            $layouts[$row->view] = $this->decode($row->positions);
        }

        if ($replace) {
            $layouts[$view] = $positions;
        } else {
            $layouts[$view] ??= $positions;
        }

        // A group takes the corner it was sized to along, see Elements.corner() in elements.js, an element its size
        $gone = array_flip([
            ...$gone,
            ...array_map(fn(string $id): string => "$id:corner", $gone),
            ...array_map(fn(string $id): string => "$id:size", $gone)
        ]);
        $db->delete('layout', ['plan_id = ?' => $plan]);
        foreach ($layouts as $name => $places) {
            $db->insert('layout', [
                'plan_id'   => $plan,
                'view'      => (string) $name,
                'positions' => Json::encode(array_diff_key($places, $gone))
            ]);
        }
    }
}
