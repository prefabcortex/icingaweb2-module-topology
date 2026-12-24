<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Extension;

use Icinga\Application\Logger;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Web\Notification;
use ipl\Html\Html;
use ipl\Sql\Connection;
use Throwable;

/**
 * For the properties forms: each extension gets a section for its fields, see {@see ExtensionHook::fields()}
 */
trait Sections
{
    /** @var array<string, non-empty-list<array{ExtensionHook, FormSection, Item}>> By the name of the module */
    private array $sections = [];

    /**
     * @param Item $item Without the settings, each extension gets it with its own
     */
    protected function addSections(Connection $db, Objects $objects, Item $item): void
    {
        foreach (Extensions::all() as $module => $hooks) {
            try {
                $own = new Item(
                    $item->kind,
                    $item->id,
                    $item->label,
                    Settings::of($db, $item->kind, $item->id, $module),
                    host: $item->host,
                    service: $item->service,
                    type: $item->type
                );
                $sections = [];
                foreach ($hooks as $hook) {
                    $section = new FormSection($this, $objects, $module, $hook->label());
                    $hook->fields($section, $own);
                    $section->finish();
                    $sections[] = [$hook, $section, $own];
                }

                $this->sections[$module] = $sections;
            } catch (Throwable $throwable) {
                Logger::error('The extension %s of the topology module failed: %s', $module, $throwable);
                $this->addHtml(Html::tag('p', ['class' => 'errors'], $this->failed($module)));
            }
        }
    }

    /**
     * Stores what the fields of each extension hold. An extension that fails keeps what it had stored.
     */
    protected function saveSections(Connection $db, int $planId): void
    {
        foreach ($this->sections as $module => $sections) {
            $item = $sections[0][2];
            $settings = [];
            try {
                foreach ($sections as [$hook, $section]) {
                    $settings = [...$settings, ...$hook->settings($section->save($db, $planId), $item)];
                }
            } catch (Throwable $throwable) {
                Logger::error('The extension %s of the topology module failed: %s', $module, $throwable);
                Notification::error($this->failed($module));

                continue;
            }

            Settings::save($db, $item->kind, $item->id, $module, $settings);
        }
    }

    private function failed(string $module): string
    {
        return sprintf($this->translate('The extension %s failed, see the log of Icinga Web'), $module);
    }
}
