<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\ProvidedHook;

use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Hook\V1\Section;
use Icinga\Module\Topology\Plan\Plans;
use Icinga\Module\Topology\Plan\Problems;
use Icinga\Module\Topology\Plan\StoredPlans;
use Icinga\Module\Topology\Tests\ProvidedHook\PlanElementTest;
use ipl\I18n\Translation;

/**
 * Another plan as an element: its name and its problems as on its tab, a click opens it. For an overview of the
 * plans of each site. The module adds it the way an extension would, public/js/plantile.js draws it.
 *
 * @see PlanElementTest
 */
final class PlanElement extends ExtensionHook
{
    use Translation;

    /** In the plans it is "topology-plan" */
    public const TYPE = 'plan';

    private readonly Plans $plans;

    /**
     * @param ?Plans $plans For the tests
     * @param ?Access $access For the tests
     */
    public function __construct(?Plans $plans = null, private ?Access $access = null)
    {
        $this->translationDomain = 'topology';
        $this->plans = $plans ?? new StoredPlans();
    }

    /**
     * The plan an element stands for
     *
     * @param array<string, mixed> $settings
     */
    public static function target(array $settings): ?int
    {
        $plan = filter_var($settings['plan'] ?? null, FILTER_VALIDATE_INT);

        return $plan === false ? null : $plan;
    }

    public function label(): string
    {
        return $this->translate('Plan');
    }

    /**
     * @return list<ElementType>
     */
    public function types(): array
    {
        return [new ElementType(self::TYPE, $this->translate('Plan'), 'sitemap')];
    }

    /**
     * @return list<string>
     */
    public function scripts(): array
    {
        return ['plantile.js'];
    }

    /**
     * @param list<Item> $items
     */
    public function decorate(array $items, Readings $readings): void
    {
        $tiles = array_filter($items, $this->isOurs(...));
        if ($tiles === []) {
            return;
        }

        $names = $this->plans->names();
        $problems = null;
        foreach ($tiles as $item) {
            $plan = self::target($item->settings);
            if ($plan === null || ! isset($names[$plan])) {
                $item->content(['hint' => $plan === null
                    ? $this->translate('Choose a plan')
                    : $this->translate('This plan is gone')]);

                continue;
            }

            // Neither its name nor its problems
            if (! $this->access()->sees($names[$plan])) {
                $item->content(['hint' => $this->translate('You may not see this plan')]);

                continue;
            }

            $problems ??= $this->plans->problems();
            $count = $problems[$plan] ?? [Problems::CRITICAL => 0, Problems::WARNING => 0];
            $item->content(['name' => $names[$plan], ...$count]);
            $item->shows(match (true) {
                $count[Problems::CRITICAL] > 0 => 'critical',
                $count[Problems::WARNING] > 0  => 'warning',
                default                        => 'ok'
            });
            $item->opens($this->plans->url($plan));
        }
    }

    public function fields(Section $section, Item $item): void
    {
        if (! $this->isOurs($item)) {
            return;
        }

        $section->add('select', 'plan', [
            'label'   => $this->translate('Plan'),
            'value'   => (string) self::target($item->settings),
            // Not spread: that would number the plans anew
            'options' => ['' => $this->translate('No plan')] + $this->choices($item)
        ]);
        $section->addHint($this->translate('Empty label: the name of the plan. A click opens it.'));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{plan?: int}
     */
    public function settings(array $values, Item $item): array
    {
        $plan = self::target($values);

        return $this->isOurs($item) && $plan !== null && isset($this->choices($item)[$plan]) ? ['plan' => $plan] : [];
    }

    /**
     * The plans an element can stand for: those the user may see, without the plan it is on. The one it stands
     * for stays, also if the user may not see it.
     *
     * @return array<int, string> Their names by their ids
     */
    private function choices(Item $item): array
    {
        $own = $this->plans->planOf($item->id);
        $chosen = self::target($item->settings);
        $choices = [];
        foreach ($this->plans->names() as $id => $name) {
            if ($id === $own) {
                continue;
            }

            if ($this->access()->sees($name)) {
                $choices[$id] = $name;
            } elseif ($id === $chosen) {
                $choices[$id] = $this->translate('A plan you may not see');
            }
        }

        return $choices;
    }

    private function access(): Access
    {
        return $this->access ??= Access::ofUser();
    }

    private function isOurs(Item $item): bool
    {
        return $item->type === 'topology-' . self::TYPE;
    }
}
