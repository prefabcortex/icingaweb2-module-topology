<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Web\Notification;

/**
 * What another module can add to the plans. It provides this hook as "Topology/V1/Extension", see doc/04-Extending.md.
 *
 * All methods do nothing by default, an extension overrides what it needs. If one of them throws, the plan is
 * shown without this extension and the error is logged.
 */
abstract class ExtensionHook
{
    /**
     * The heading of its fields in the properties
     */
    public function label(): string
    {
        return '';
    }

    /**
     * Says what the extension adds to a plan before it is drawn: looks, rows, badges and actions of its items,
     * and what the elements of its own types show, see {@see Item}. Called each time the plan is loaded, also every
     * few seconds while it is shown, so ask {@see Readings} for all values at once.
     *
     * @param list<Item> $items The plan itself, then all its groups, elements and connections
     */
    public function decorate(array $items, Readings $readings): void
    {
    }

    /**
     * Does what a click on an element of one of its types does, see {@see Item::acts()}. Called as the user who
     * clicked, and only if {@see decorate()} offers it to this user at this moment. The item and its settings are read
     * from the database. Tell the user what happened with Notification.
     *
     * @see Notification
     *
     * @param string $name As given to {@see Item::acts()}
     */
    public function act(Item $item, string $name): void
    {
    }

    /**
     * Adds its fields to the properties of a plan, element, group or connection in the edit mode. Fill them with
     * the "value" option from {@see Item::$settings}.
     */
    public function fields(Section $section, Item $item): void
    {
    }

    /**
     * What is stored for an item when its properties are saved. The module stores it with the plan: it is copied
     * and deleted with it and part of its snapshots.
     *
     * @param array<string, mixed> $values The values of its fields, by their names
     *
     * @return array<string, mixed> Must fit into JSON. If empty, nothing is stored.
     */
    public function settings(array $values, Item $item): array
    {
        return array_filter($values, fn(mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * The settings of an item of a plan that was copied. An extension that stores ids of other items of the plan
     * replaces them here, the copies have new ones.
     *
     * @param array<string, mixed> $settings As stored for the item of the plan that was copied
     * @param array<string, array<int, int>> $ids The new ids by "element", "group" or "connection" and the old id
     *
     * @return array<string, mixed>
     */
    public function copied(array $settings, array $ids): array
    {
        return $settings;
    }

    /**
     * The types of elements it adds. The edit mode has a tool for each.
     *
     * @return list<ElementType>
     */
    public function types(): array
    {
        return [];
    }

    /**
     * The shapes it adds to those an element can have, each drawn by a script of the extension
     *
     * @return array<string, string> The label for the properties by the name, which is made of lower case letters
     *     and digits. With the name of the module in front it is the name of the shape everywhere else, like
     *     "topologyshapes-router".
     */
    public function shapes(): array
    {
        return [];
    }

    /**
     * The buttons it adds above the plan, after those of the view. Each is on or off, for its scripts.
     *
     * @return list<Button>
     */
    public function buttons(): array
    {
        return [];
    }

    /**
     * The scripts that draw its types and shapes and react to its buttons, loaded with the scripts of the plan
     *
     * @return list<string> Files in public/js of the extension, like "gauges.js"
     */
    public function scripts(): array
    {
        return [];
    }
}
