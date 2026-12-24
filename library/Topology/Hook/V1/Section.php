<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use ipl\Html\Contract\FormElement;

/**
 * The part of the properties of an item that belongs to an extension. Its fields save like those of the module:
 * each change at once.
 */
interface Section
{
    /**
     * Adds a field. Its name is the key of its value in {@see ExtensionHook::settings()}.
     *
     * @param string $type A type of ipl, like "text", "number", "select" or "checkbox"
     * @param array<string, mixed> $options As for a form of ipl: label, description, options, validators, value
     */
    public function add(string $type, string $name, array $options = []): FormElement;

    /**
     * Adds a field for one value of the performance data of a service, as "host!service!value". It suggests
     * what there is and takes only what the user may see.
     *
     * @param array<string, mixed> $options As for a form of ipl
     */
    public function addValue(string $name, array $options = []): FormElement;

    /**
     * Adds a field for an icon of Font Awesome, by its name, with a preview. It has a label and a description, the
     * options can replace them.
     *
     * @param array<string, mixed> $options As for a form of ipl
     */
    public function addIcon(string $name, array $options = []): FormElement;

    /**
     * Adds a field for a host of Icinga, by its name. It suggests what there is and takes only what the user may see.
     *
     * @param array<string, mixed> $options As for a form of ipl
     */
    public function addHost(string $name, array $options = []): FormElement;

    /**
     * Adds a field for a service of Icinga, as "host!service", like {@see addHost()}
     *
     * @param array<string, mixed> $options As for a form of ipl
     */
    public function addService(string $name, array $options = []): FormElement;

    /**
     * Adds a field for a host group of Icinga, by its name. It suggests those the user may see hosts of.
     *
     * @param array<string, mixed> $options As for a form of ipl
     */
    public function addHostGroup(string $name, array $options = []): FormElement;

    /**
     * Adds a field for a service group of Icinga, like {@see addHostGroup()}
     *
     * @param array<string, mixed> $options As for a form of ipl
     */
    public function addServiceGroup(string $name, array $options = []): FormElement;

    /**
     * Adds the fields for a value that is shown on a scale: the value like {@see addValue()}, and its minimum,
     * maximum, warning and critical thresholds as "{name}_min", "{name}_max", "{name}_warning" and
     * "{name}_critical". Those four are optional, {@see Reading::tuned()} puts them over what the check says.
     *
     * @param array<string, mixed> $options For the field of the value
     * @param array<string, mixed> $settings What is stored, to fill the fields, see {@see Item::$settings}
     */
    public function addMeter(string $name, array $options = [], array $settings = []): void;

    /**
     * Adds a field to upload a picture: PNG, JPEG, WebP or SVG, 2 MB at most, and a button to remove it below all the
     * fields. The module stores the file with the plan. {@see ExtensionHook::settings()} gets its id and its size in
     * pixels, null without a picture. The page "topology/picture" with this id is the picture, for all who may see
     * the plan.
     *
     * @param array<string, mixed> $options As for a form of ipl
     * @param array<string, mixed> $settings What is stored, see {@see Item::$settings}
     *
     * @return ?array{id: string, width: int, height: int} The picture as it will be saved, for fields that need one
     */
    public function addPicture(string $name, array $options = [], array $settings = []): ?array;

    /**
     * Adds a line of text between the fields
     */
    public function addHint(string $text): void;

    /**
     * What a field holds now: as sent, else as given with its options. Null before it was added.
     */
    public function value(string $name): mixed;

    /**
     * What was sent for a field, also before it was added. Null if the form was not sent.
     */
    public function sent(string $name): mixed;
}
