<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Extension;

use Icinga\Exception\Json\JsonDecodeException;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Model\ExtensionSetting;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Util\Json;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;

/**
 * What the extensions have stored for a plan and its items. The rows stay when an extension is disabled or removed,
 * nothing reads them then.
 */
final class Settings
{
    /** The column of the item, by its kind */
    private const COLUMNS = [
        'plan'       => 'plan_id',
        'element'    => 'element_id',
        'group'      => 'group_id',
        'connection' => 'connection_id'
    ];

    /**
     * @return array<string, array<string, array<string, mixed>>> By module and the name of the item, like "element:3"
     */
    public static function ofPlan(Connection $db, Plan $plan): array
    {
        $ids = [
            'plan'       => [$plan->id],
            'element'    => array_keys($plan->elements),
            'group'      => array_keys($plan->groups),
            'connection' => array_column($plan->connections, 'id')
        ];
        $owners = Filter::any();
        foreach (self::COLUMNS as $kind => $column) {
            if ($ids[$kind] === []) {
                continue;
            }

            $owners->add(Filter::equal($column, $ids[$kind]));
        }

        $settings = [];
        foreach ($owners->isEmpty() ? [] : ExtensionSetting::on($db)->filter($owners) as $row) {
            foreach (self::COLUMNS as $kind => $column) {
                if ($row->$column === null) {
                    continue;
                }

                $settings[$row->module]["$kind:{$row->$column}"] = self::decode($row->settings);
            }
        }

        return $settings;
    }

    /**
     * @return array<string, mixed>
     */
    public static function of(Connection $db, Kind $kind, int $id, string $module): array
    {
        $row = ExtensionSetting::on($db)
            ->filter(Filter::all(Filter::equal(self::COLUMNS[$kind->value], $id), Filter::equal('module', $module)))
            ->first();

        return $row === null ? [] : self::decode($row->settings);
    }

    /**
     * Replaces what a module has stored for an item, without settings nothing is stored
     *
     * @param array<string, mixed> $settings
     */
    public static function save(Connection $db, Kind $kind, int $id, string $module, array $settings): void
    {
        $column = self::COLUMNS[$kind->value];
        $db->delete('extension_setting', ["$column = ?" => $id, 'module = ?' => $module]);
        if ($settings === []) {
            return;
        }

        $db->insert('extension_setting', [
            $column    => $id,
            'module'   => $module,
            // As it was typed, so it can be read and searched in the database
            'settings' => Json::encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ]);
    }

    /**
     * @return array<string, mixed> Empty if it is not what an extension can have stored
     */
    private static function decode(string $json): array
    {
        try {
            $settings = Json::decode($json, true);
        } catch (JsonDecodeException) {
            return [];
        }

        return is_array($settings) ? array_filter($settings, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }
}
