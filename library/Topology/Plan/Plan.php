<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Topology\Model\Connection as ConnectionModel;
use Icinga\Module\Topology\Model\Element as ElementModel;
use Icinga\Module\Topology\Model\ElementGroup;
use Icinga\Module\Topology\Model\Layout;
use Icinga\Module\Topology\Model\ShownValue;
use ipl\Sql\Connection as Db;
use ipl\Stdlib\Filter;
use UnexpectedValueException;

/**
 * A plan as stored in the database
 */
final readonly class Plan
{
    /**
     * @param array<int, Group> $groups
     * @param array<int, Element> $elements
     * @param list<Connection> $connections
     * @param array<string, string> $layouts positions as JSON, by view
     */
    public function __construct(
        public array $groups,
        public array $elements,
        public array $connections,
        public array $layouts,
        public int $id = 0,
        public string $name = ''
    ) {
    }

    public static function load(Db $db, int $planId, string $name = ''): self
    {
        $plan = Filter::equal('plan_id', $planId);

        $groups = [];
        foreach (ElementGroup::on($db)->filter($plan)->orderBy('id') as $row) {
            $groups[$row->id] = new Group($row->id, $row->label, $row->icon, $row->parent_id);
        }

        $rows = iterator_to_array(ElementModel::on($db)->filter($plan)->orderBy('id'), false);
        $connectionRows = iterator_to_array(ConnectionModel::on($db)->filter($plan)->orderBy('id'), false);
        $values = self::values(
            $db,
            array_map(fn(ElementModel $row): int => $row->id, $rows),
            array_map(fn(ConnectionModel $row): int => $row->id, $connectionRows)
        );
        $shown = fn(string $owner, int $id, string $place): array => $values[$owner][$id][$place] ?? [];

        $elements = [];
        foreach ($rows as $row) {
            $elements[$row->id] = new Element(
                $row->id,
                $row->label,
                $row->icon,
                $row->shape,
                $row->host,
                $row->show_address === 'y',
                $row->group_id,
                $shown('element_id', $row->id, Value::INFO),
                $shown('element_id', $row->id, Value::TABLE),
                Trend::of($row->trend, $shown('element_id', $row->id, Value::TREND), $row->trend_max),
                $row->type
            );
        }

        $end = fn(?int $element, ?int $group): Element|Group => match (true) {
            $element !== null => $elements[$element],
            $group !== null => $groups[$group],
            default => throw new UnexpectedValueException('A connection ends at neither an element nor a group')
        };

        $connections = [];
        foreach ($connectionRows as $row) {
            $connections[] = new Connection(
                $row->id,
                $end($row->from_id, $row->from_group_id),
                $end($row->to_id, $row->to_group_id),
                $row->label ?? '',
                $row->service,
                $shown('connection_id', $row->id, Value::TABLE),
                Trend::of($row->trend, $shown('connection_id', $row->id, Value::TREND), $row->trend_max)
            );
        }

        $layouts = [];
        foreach (Layout::on($db)->filter($plan) as $row) {
            $layouts[$row->view] = $row->positions;
        }

        return new self($groups, $elements, $connections, $layouts, $planId, $name);
    }

    /**
     * The services the plan needs, as "host!service"
     *
     * @return list<string>
     */
    public function services(): array
    {
        $values = [];
        foreach ($this->elements as $element) {
            $values = [...$values, ...$element->info, ...$element->table, ...$element->trend->values ?? []];
        }

        foreach ($this->connections as $connection) {
            $values = [...$values, ...$connection->table, ...$connection->trend->values ?? []];
        }

        return array_values(array_unique([
            ...array_filter(array_column($this->connections, 'service'), is_string(...)),
            ...array_map(fn(Value $value): string => $value->service(), $values)
        ]));
    }

    /**
     * The values the elements and connections show, by owner column, its id and place
     *
     * @param list<int> $elements
     * @param list<int> $connections
     *
     * @return array<string, array<int, array<string, list<Value>>>>
     */
    private static function values(Db $db, array $elements, array $connections): array
    {
        $owners = Filter::any();
        if ($elements !== []) {
            $owners->add(Filter::equal('element_id', $elements));
        }

        if ($connections !== []) {
            $owners->add(Filter::equal('connection_id', $connections));
        }

        $values = [];
        foreach ($owners->isEmpty() ? [] : ShownValue::on($db)->filter($owners)->orderBy('id') as $row) {
            [$owner, $id] = $row->element_id !== null
                ? ['element_id', $row->element_id]
                : ['connection_id', (int) $row->connection_id];
            $values[$owner][$id][$row->place][] = new Value($row->host, $row->service, $row->label);
        }

        return $values;
    }
}
