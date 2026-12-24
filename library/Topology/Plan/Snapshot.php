<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Application\Logger;
use Icinga\Authentication\Auth;
use Icinga\Exception\Json\JsonDecodeException;
use Icinga\Module\Topology\Extension\Picture;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Model\Connection as ConnectionModel;
use Icinga\Module\Topology\Model\Element;
use Icinga\Module\Topology\Model\ElementGroup;
use Icinga\Module\Topology\Tests\Plan\SnapshotTest;
use Icinga\Util\Json;
use ipl\Sql\Connection;
use PDO;
use Throwable;
use UnexpectedValueException;

/**
 * @phpstan-type Row array<string, int|float|string|null>
 * @phpstan-type Rows array<Row>
 * @phpstan-type Summary array{id: int, ctime: int, username: string, groups: int, elements: int, connections: int}
 * @phpstan-type Content array{plan: Row, element_group: Rows, element: Rows,
 *     connection: Rows, shown_value: Rows, extension_setting?: Rows, layout: Rows}
 *
 * A plan at some time: all its rows with their ids, to jump back to it. The steps of undo and redo are the same, in a
 * table of their own.
 *
 * @see SnapshotTest
 */
final class Snapshot
{
    /** How many are kept for each plan */
    private const KEEP = 10;

    /** How many steps of undo are kept for each plan */
    private const STEPS = 50;

    /** After how many milliseconds the steps of another edit session are dropped */
    private const STEP_AGE = 24 * 60 * 60 * 1000;

    /** The columns of the plan that are its view, not its name */
    private const VIEW = ['worst', 'focus', 'highlight', 'line_style', 'direction', 'collapse'];

    /** The kind of node in the keys of the positions by table */
    private const KINDS = ['element_group' => 'group', 'element' => 'element', 'connection' => 'connection'];

    /** The tables with the rows of a plan, in the order they are filled */
    private const TABLES = ['element_group', 'element', 'connection', 'shown_value', 'extension_setting', 'layout'];

    /** What the columns point to */
    private const REFERENCES = [
        'parent_id'     => 'group',
        'group_id'      => 'group',
        'from_group_id' => 'group',
        'to_group_id'   => 'group',
        'from_id'       => 'element',
        'to_id'         => 'element',
        'element_id'    => 'element',
        'connection_id' => 'connection'
    ];

    /**
     * Saves the plan before a change: as a step of undo, and as a snapshot before the first one of an edit session.
     * topology.js sends the same "session" with all of them.
     *
     * @param ?string $session None if the change is not of an edit session, then nothing is saved
     */
    public static function before(Connection $db, int $planId, ?string $session): void
    {
        $taken = fn(): bool => $db->fetchScalar(
            'SELECT 1 FROM snapshot WHERE plan_id = ? AND session = ?',
            [$planId, $session]
        ) !== false;
        if ($session === null || $session === '') {
            return;
        }

        if (! $taken()) {
            self::take($db, $planId, $session);
        }

        self::addStep($db, $planId, $session);
    }

    /**
     * The ids of the newest steps of a plan to undo and to redo, of any edit session, 0 if there is none
     *
     * @return array{undo: int, redo: int}
     */
    public static function steps(Connection $db, int $planId): array
    {
        /** @var array<string, int|string> $newest */
        $newest = $db->fetchPairs('SELECT redo, MAX(id) FROM undo_step WHERE plan_id = ? GROUP BY redo', [$planId]);

        return ['undo' => (int) ($newest['n'] ?? 0), 'redo' => (int) ($newest['y'] ?? 0)];
    }

    /**
     * Takes back the last change of a plan, or makes the last one taken back again
     *
     * @return bool False if there is none or it is of another edit session, then nothing changes
     */
    public static function undo(Connection $db, int $planId, string $session, bool $redo = false): bool
    {
        /** @var bool */
        return $db->transaction(function (Connection $db) use ($planId, $session, $redo): bool {
            // Two at once would take the same step
            self::row($db, 'SELECT id FROM plan WHERE id = ? FOR UPDATE', [$planId]);
            $step = self::row(
                $db,
                'SELECT id, session, content FROM undo_step WHERE plan_id = ? AND redo = ? ORDER BY id DESC LIMIT 1',
                [$planId, $redo ? 'y' : 'n']
            );
            if ($step === null || $step['session'] !== $session) {
                return false;
            }

            self::insertStep($db, $planId, $session, ! $redo);
            self::write($db, $planId, self::decode((string) $step['content']));
            $db->delete('undo_step', ['id = ?' => $step['id']]);

            return true;
        });
    }

    /**
     * Saves the plan if it differs from the newest snapshot, and drops the oldest ones
     *
     * @return bool Whether one was saved
     */
    public static function take(Connection $db, int $planId, string $session = ''): bool
    {
        $content = Json::encode(self::read($db, $planId));
        $latest = self::row(
            $db,
            'SELECT id, content FROM snapshot WHERE plan_id = ? ORDER BY id DESC LIMIT 1',
            [$planId]
        );
        if ($latest !== null && $latest['content'] === $content) {
            // Same as the newest, which now also stands for this session
            if ($session !== '') {
                $db->update('snapshot', ['session' => $session], ['id = ?' => $latest['id']]);
            }

            return false;
        }

        $db->insert('snapshot', [
            'plan_id'  => $planId,
            'ctime'    => (int) (microtime(true) * 1000),
            'username' => Auth::getInstance()->getUser()?->getUsername() ?? '',
            'session'  => $session,
            'content'  => $content
        ]);

        self::dropOldest($db, 'snapshot', $planId, self::KEEP);

        return true;
    }

    /**
     * The snapshots of a plan, the newest first
     *
     * @return list<Summary>
     */
    public static function of(Connection $db, int $planId): array
    {
        $snapshots = [];
        $rows = self::rows(
            $db,
            'SELECT id, ctime, username, content FROM snapshot WHERE plan_id = ? ORDER BY id DESC',
            [$planId]
        );
        foreach ($rows as $row) {
            $content = self::decode((string) $row['content']);
            $snapshots[] = [
                'id'          => (int) $row['id'],
                'ctime'       => (int) $row['ctime'],
                'username'    => (string) $row['username'],
                'groups'      => count($content['element_group']),
                'elements'    => count($content['element']),
                'connections' => count($content['connection'])
            ];
        }

        return $snapshots;
    }

    /**
     * Replaces the plan with the snapshot, after saving it as it is now
     *
     * @param ?string $session The edit session that can undo it
     */
    public static function restore(Connection $db, int $snapshotId, ?string $session = null): void
    {
        $db->transaction(function (Connection $db) use ($snapshotId, $session): void {
            $row = self::row($db, 'SELECT plan_id, content FROM snapshot WHERE id = ?', [$snapshotId]);
            if ($row === null) {
                throw new UnexpectedValueException('Unknown snapshot');
            }

            $planId = (int) $row['plan_id'];
            self::take($db, $planId);
            if ($session !== null && $session !== '') {
                self::addStep($db, $planId, $session);
            }

            self::write($db, $planId, self::decode((string) $row['content']));
        });
    }

    /**
     * Creates a new plan with the rows of the plan, all with new ids, without its snapshots
     *
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module, each is told the new ids, see
     *     {@see ExtensionHook::copied()}
     *
     * @return int The id of the new plan
     */
    public static function copy(Connection $db, int $planId, string $name, array $extensions = []): int
    {
        /** @var int */
        return $db->transaction(function (Connection $db) use ($planId, $name, $extensions): int {
            $content = self::read($db, $planId);
            // The collapsed groups are set below, with their new ids
            $db->insert('plan', [...$content['plan'], 'name' => $name, 'collapse' => null]);
            $newId = (int) $db->lastInsertId('plan_id_seq');

            // The new ids by kind and old id
            $ids = ['group' => [], 'element' => [], 'connection' => []];
            foreach (self::TABLES as $table) {
                foreach ($content[$table] ?? [] as $row) {
                    $old = (int) ($row['id'] ?? 0);
                    unset($row['id']);
                    // The settings of an item have no plan
                    $row = [...$row, ...(isset($row['plan_id']) ? ['plan_id' => $newId] : [])];
                    if ($table === 'extension_setting') {
                        $row['settings'] = self::copied($extensions, $row, $ids);
                    }

                    // A group may be in one with a higher id: its parent is set below
                    foreach ($table === 'element_group' ? [] : self::REFERENCES as $column => $kind) {
                        if (! isset($row[$column])) {
                            continue;
                        }

                        $row[$column] = $ids[$kind][(int) $row[$column]];
                    }

                    $db->insert($table, [
                        ...$row,
                        ...($table === 'element_group' ? ['parent_id' => null] : []),
                        ...($table === 'layout' ? [
                            'view'      => self::mapView((string) $row['view'], $ids),
                            'positions' => self::mapKeys((string) $row['positions'], $ids)
                        ] : [])
                    ]);
                    if (! isset(self::KINDS[$table])) {
                        continue;
                    }

                    $ids[self::KINDS[$table]][$old] = (int) $db->lastInsertId($table . '_id_seq');
                }
            }

            Picture::copy($db, $planId, $newId);
            foreach ($content['element_group'] as $group) {
                if ($group['parent_id'] === null) {
                    continue;
                }

                $db->update(
                    'element_group',
                    ['parent_id' => $ids['group'][(int) $group['parent_id']]],
                    ['id = ?' => $ids['group'][(int) $group['id']]]
                );
            }

            if ($content['plan']['collapse'] !== null && $content['plan']['collapse'] !== '') {
                $collapse = array_map(
                    fn(string $id): int|string => $ids['group'][(int) $id] ?? $id,
                    explode(',', (string) $content['plan']['collapse'])
                );
                $db->update('plan', ['collapse' => implode(',', $collapse)], ['id = ?' => $newId]);
            }

            return $newId;
        });
    }

    /**
     * Replaces the ids in keys like element:12 by the new ones
     *
     * @param array<string, array<int, int>> $ids By kind (group, element or connection) and old id
     */
    public static function mapKeys(string $text, array $ids): string
    {
        return (string) preg_replace_callback(
            '/(group|element|connection):(\d+)/',
            fn(array $match): string => $match[1] . ':' . ($ids[$match[1]][(int) $match[2]] ?? $match[2]),
            $text
        );
    }

    /**
     * The view of a layout, like right:group:3:group:7, with the new ids of the groups, sorted as topology.js does
     *
     * @param array<string, array<int, int>> $ids By kind (group, element or connection) and old id
     */
    public static function mapView(string $view, array $ids): string
    {
        $groups = explode(':', self::mapKeys($view, $ids));
        $direction = array_shift($groups);
        $groups = array_map(fn(array $pair): string => implode(':', $pair), array_chunk($groups, 2));
        sort($groups, SORT_STRING);

        return implode(':', [$direction, ...$groups]);
    }

    /**
     * Saves the plan as a step of undo. After a new change there is nothing to redo.
     */
    private static function addStep(Connection $db, int $planId, string $session): void
    {
        self::insertStep($db, $planId, $session, false);
        self::dropOldest($db, 'undo_step', $planId, self::STEPS);
        $db->delete('undo_step', ['plan_id = ?' => $planId, 'redo = ?' => 'y']);
        $db->delete('undo_step', [
            'plan_id = ?'  => $planId,
            'session != ?' => $session,
            'ctime < ?'    => (int) (microtime(true) * 1000) - self::STEP_AGE
        ]);
    }

    private static function insertStep(Connection $db, int $planId, string $session, bool $redo): void
    {
        $db->insert('undo_step', [
            'plan_id' => $planId,
            'ctime'   => (int) (microtime(true) * 1000),
            'session' => $session,
            'redo'    => $redo ? 'y' : 'n',
            'content' => Json::encode(self::read($db, $planId))
        ]);
    }

    /**
     * Keeps only the newest rows of a plan
     */
    private static function dropOldest(Connection $db, string $table, int $planId, int $keep): void
    {
        $ids = $db->fetchCol("SELECT id FROM $table WHERE plan_id = ? ORDER BY id DESC", [$planId]);
        $old = array_slice($ids, $keep);
        if ($old === []) {
            return;
        }

        $db->delete($table, ['id IN (?)' => $old]);
    }

    /**
     * Replaces all rows of the plan
     *
     * @param Content $content
     */
    private static function write(Connection $db, int $planId, array $content): void
    {
        // The shown values and the settings of the extensions go with their elements, groups and connections
        foreach (['connection', 'element', 'element_group', 'layout', 'extension_setting'] as $table) {
            $db->delete($table, ['plan_id = ?' => $planId]);
        }

        // A group may be in one with a higher id: insert all, then set the parents
        foreach ($content['element_group'] as $group) {
            $db->insert('element_group', [...$group, 'parent_id' => null]);
        }

        foreach ($content['element_group'] as $group) {
            if ($group['parent_id'] === null) {
                continue;
            }

            $db->update('element_group', ['parent_id' => $group['parent_id']], ['id = ?' => $group['id']]);
        }

        // One from before the extensions has no settings
        foreach (['element', 'connection', 'shown_value', 'extension_setting', 'layout'] as $table) {
            foreach ($content[$table] ?? [] as $line) {
                $db->insert($table, $line);
            }
        }

        $db->update('plan', $content['plan'], ['id = ?' => $planId]);
    }

    /**
     * The settings of an extension for the copy of an item, as the extension wants them
     *
     * @param array<string, list<ExtensionHook>> $extensions
     * @param Row $row
     * @param array<string, array<int, int>> $ids By kind (group, element or connection) and old id
     */
    private static function copied(array $extensions, array $row, array $ids): string
    {
        $stored = (string) $row['settings'];
        $hooks = $extensions[(string) $row['module']] ?? [];
        try {
            /** @var ?array<string, mixed> $settings */
            $settings = Json::decode($stored, true);
            if ($hooks === [] || ! is_array($settings)) {
                return $stored;
            }

            foreach ($hooks as $hook) {
                $settings = $hook->copied($settings, $ids);
            }

            return Json::encode($settings);
        } catch (JsonDecodeException) {
            return $stored;
        } catch (Throwable $throwable) {
            Logger::error('The extension %s of the topology module failed: %s', $row['module'], $throwable);

            return $stored;
        }
    }

    /**
     * @param list<mixed> $values
     *
     * @return Rows
     */
    private static function rows(Connection $db, string $sql, array $values): array
    {
        /** @var Rows $rows */
        $rows = $db->prepexec($sql, $values)->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param list<mixed> $values
     *
     * @return ?Row
     */
    private static function row(Connection $db, string $sql, array $values): ?array
    {
        return self::rows($db, $sql, $values)[0] ?? null;
    }

    /**
     * @return Content
     */
    private static function decode(string $json): array
    {
        /** @var Content */
        return Json::decode($json, true);
    }

    /**
     * @return Content
     */
    private static function read(Connection $db, int $planId): array
    {
        $content = [
            'plan' => self::row($db, 'SELECT ' . implode(', ', self::VIEW) . ' FROM plan WHERE id = ?', [$planId]) ?? []
        ];
        $models = [
            'element_group' => new ElementGroup(),
            'element'       => new Element(),
            'connection'    => new ConnectionModel()
        ];
        foreach ($models as $table => $model) {
            $columns = implode(', ', ['id', ...$model->getColumns()]);
            $content[$table] = self::rows($db, "SELECT $columns FROM $table WHERE plan_id = ? ORDER BY id", [$planId]);
        }

        $content['shown_value'] = self::rows(
            $db,
            'SELECT v.* FROM shown_value v'
            . ' LEFT JOIN element e ON e.id = v.element_id LEFT JOIN connection c ON c.id = v.connection_id'
            . ' WHERE e.plan_id = ? OR c.plan_id = ? ORDER BY v.id',
            [$planId, $planId]
        );
        $content['extension_setting'] = self::rows(
            $db,
            'SELECT s.* FROM extension_setting s LEFT JOIN element e ON e.id = s.element_id'
            . ' LEFT JOIN element_group g ON g.id = s.group_id LEFT JOIN connection c ON c.id = s.connection_id'
            . ' WHERE s.plan_id = ? OR e.plan_id = ? OR g.plan_id = ? OR c.plan_id = ? ORDER BY s.id',
            [$planId, $planId, $planId, $planId]
        );
        $content['layout'] = self::rows($db, 'SELECT * FROM layout WHERE plan_id = ? ORDER BY view', [$planId]);

        return $content;
    }
}
