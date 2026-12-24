<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Extension;

use Icinga\Application\Hook;
use Icinga\Application\Icinga;
use Icinga\Application\Logger;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Hook\V1\Action;
use Icinga\Module\Topology\Hook\V1\Button;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Plan\Element;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Tests\Extension\ExtensionsTest;
use Throwable;

/**
 * The modules that extend the plans, see {@see ExtensionHook}
 *
 * @see ExtensionsTest
 */
final class Extensions
{
    /** What a type or shape is named after its module, and a script in public/js */
    private const NAME = '/^[a-z0-9]{1,30}$/';

    private const SCRIPT = '~^[\w-]+(/[\w-]+)*\.js$~';

    /**
     * @return array<string, non-empty-list<ExtensionHook>> By the name of their module, one can provide several
     */
    public static function all(): array
    {
        try {
            $hooks = Hook::all('Topology/V1/Extension');
        } catch (Throwable $throwable) {
            Logger::error('Failed to load the extensions of the topology module: %s', $throwable);

            return [];
        }

        $extensions = [];
        foreach ($hooks as $hook) {
            if (
                ! $hook instanceof ExtensionHook
                || preg_match('/^Icinga\\\\Module\\\\(\w+)\\\\/', $hook::class, $match) !== 1
            ) {
                continue;
            }

            $extensions[lcfirst($match[1])][] = $hook;
        }

        return $extensions;
    }

    /**
     * The types of elements of all extensions
     *
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module
     *
     * @return array<string, ElementType> By their full names, like "topologygauges-dial"
     */
    public static function types(array $extensions): array
    {
        $types = [];
        foreach ($extensions as $module => $hooks) {
            foreach ($hooks as $hook) {
                foreach (self::ask($module, $hook->types(...)) ?? [] as $type) {
                    if (! $type instanceof ElementType) {
                        continue;
                    }

                    $types["$module-$type->name"] = $type;
                }
            }
        }

        return $types;
    }

    /**
     * The shapes of all extensions
     *
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module
     *
     * @return array<string, string> Their labels by their full names, like "topologyshapes-router"
     */
    public static function shapes(array $extensions): array
    {
        $shapes = [];
        foreach ($extensions as $module => $hooks) {
            foreach ($hooks as $hook) {
                foreach (self::ask($module, $hook->shapes(...)) ?? [] as $name => $label) {
                    if (! is_string($label) || preg_match(self::NAME, (string) $name) !== 1) {
                        continue;
                    }

                    $shapes["$module-$name"] = $label;
                }
            }
        }

        return $shapes;
    }

    /**
     * The buttons of all extensions
     *
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module
     *
     * @return array<string, Button> By their parameters in the URL, like "mymodule-watch"
     */
    public static function buttons(array $extensions): array
    {
        $buttons = [];
        foreach ($extensions as $module => $hooks) {
            foreach ($hooks as $hook) {
                foreach (self::ask($module, $hook->buttons(...)) ?? [] as $button) {
                    if (! $button instanceof Button) {
                        continue;
                    }

                    $buttons["$module-$button->name"] = $button;
                }
            }
        }

        return $buttons;
    }

    /**
     * The scripts of all extensions
     *
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module
     *
     * @return list<array{string, string, string}> Of each that is there its path, the folder of the scripts of its
     *     module and the name of the module
     */
    public static function scripts(array $extensions): array
    {
        $scripts = [];
        foreach ($extensions as $module => $hooks) {
            try {
                $dir = Icinga::app()->getModuleManager()->getModule($module)->getJsDir();
            } catch (Throwable) {
                continue;
            }

            foreach ($hooks as $hook) {
                foreach (self::ask($module, $hook->scripts(...)) ?? [] as $name) {
                    $file = $dir . DIRECTORY_SEPARATOR . $name;
                    // Only what is in its public/js
                    if (! is_string($name) || preg_match(self::SCRIPT, $name) !== 1 || ! is_file($file)) {
                        Logger::error('The extension %s of the topology module has no script %s', $module, $name);

                        continue;
                    }

                    $scripts[] = [$file, $dir, $module];
                }
            }
        }

        return $scripts;
    }

    /**
     * The names the scripts of the extensions have for require(), like "topologygauges/gauges"
     *
     * @param list<array{string, string, string}> $scripts See {@see scripts()}
     *
     * @return list<string>
     */
    public static function scriptNames(array $scripts): array
    {
        return array_map(
            fn(array $script): string => $script[2] . '/' . substr($script[0], strlen($script[1]) + 1, -3),
            $scripts
        );
    }

    /**
     * Lets each extension say what it adds to the items. Where two set the same look, the later one wins.
     *
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module
     * @param array<string, GraphItem> $items By their names in the plan
     * @param array<string, array<string, array<string, mixed>>> $settings See {@see Settings::ofPlan()}
     *
     * @return array{failed: list<string>, actions: list<Action>, contents: array<string, object>} The modules that
     *     failed, the plan is drawn without them, the actions of the plan itself, and its content by module
     */
    public static function decorate(
        array $extensions,
        Plan $plan,
        array $items,
        array $settings,
        Readings $readings
    ): array {
        $failed = [];
        $actions = [];
        $contents = [];
        foreach ($extensions as $module => $hooks) {
            $seen = self::items($plan, $items, $settings[$module] ?? []);
            try {
                foreach ($hooks as $hook) {
                    $hook->decorate($seen, $readings);
                }
            } catch (Throwable $throwable) {
                Logger::error('The extension %s of the topology module failed: %s', $module, $throwable);
                $failed[] = $module;

                continue;
            }

            foreach ($seen as $item) {
                $added = $item->added();
                if ($item->kind === Kind::Plan) {
                    $actions = [...$actions, ...$added['actions']];
                    if ($added['content'] !== null) {
                        $contents[$module] = (object) $added['content'];
                    }

                    continue;
                }

                // Only the extension of a type says what its elements show and how they are
                $own = $item->type !== null && str_starts_with($item->type, "$module-");
                ($items[$item->key()] ?? null)?->add($item->look(), [
                    ...$added,
                    'content' => $own ? $added['content'] : null,
                    'shown'   => $own ? $added['shown'] : null,
                    'opens'   => $own ? $added['opens'] : null,
                    'acts'    => $own ? $added['acts'] : []
                ]);
            }
        }

        return ['failed' => $failed, 'actions' => $actions, 'contents' => $contents];
    }

    /**
     * Does what the user clicked on an element, if the extension of its type offers it to this user now. What the
     * extension throws while doing it is left to the caller.
     *
     * @param array<string, list<ExtensionHook>> $extensions By the name of their module
     * @param array<string, GraphItem> $items By their names in the plan
     * @param array<string, array<string, array<string, mixed>>> $settings See {@see Settings::ofPlan()}
     * @param string $name See {@see Item::acts()}
     *
     * @return bool Whether it was offered
     */
    public static function act(
        array $extensions,
        Plan $plan,
        array $items,
        array $settings,
        Readings $readings,
        Element $element,
        string $name
    ): bool {
        $module = explode('-', (string) $element->type)[0];
        foreach ($extensions[$module] ?? [] as $hook) {
            $seen = self::items($plan, $items, $settings[$module] ?? []);
            $decorated = self::ask($module, function () use ($hook, $seen, $readings): bool {
                $hook->decorate($seen, $readings);

                return true;
            });
            // What it offered before it failed does not count
            foreach ($decorated === true ? $seen : [] as $item) {
                if (
                    $item->kind === Kind::Element && $item->id === $element->id
                    && in_array($name, array_column($item->added()['acts'], 'name'), true)
                ) {
                    $hook->act($item, $name);

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * What an extension answers, null if it throws
     *
     * @template T
     *
     * @param callable(): T $question
     *
     * @return ?T
     */
    private static function ask(string $module, callable $question): mixed
    {
        try {
            return $question();
        } catch (Throwable $throwable) {
            Logger::error('The extension %s of the topology module failed: %s', $module, $throwable);

            return null;
        }
    }

    /**
     * The plan and its items as an extension sees them
     *
     * @param array<string, GraphItem> $drawn
     * @param array<string, array<string, mixed>> $settings Of the extension, by the name of the item
     *
     * @return list<Item>
     */
    private static function items(Plan $plan, array $drawn, array $settings): array
    {
        $item = fn(
            Kind $kind,
            int $id,
            string $label,
            ?string $host = null,
            ?string $service = null,
            ?string $type = null
        ): Item => new Item(
            $kind,
            $id,
            $label,
            $settings["$kind->value:$id"] ?? [],
            ($drawn["$kind->value:$id"] ?? null)?->stateText(),
            ($drawn["$kind->value:$id"] ?? null)?->isHandled() ?? false,
            $host,
            $service,
            $type
        );

        $items = [$item(Kind::Plan, $plan->id, $plan->name)];
        foreach ($plan->groups as $group) {
            $items[] = $item(Kind::Group, $group->id, $group->label);
        }

        foreach ($plan->elements as $element) {
            $items[] = $item(Kind::Element, $element->id, $element->label, $element->host, type: $element->type);
        }

        foreach ($plan->connections as $connection) {
            $items[] = $item(Kind::Connection, $connection->id, $connection->label, service: $connection->service);
        }

        return $items;
    }
}
