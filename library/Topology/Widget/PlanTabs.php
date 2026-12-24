<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use Icinga\Module\Topology\Model\Plan;
use Icinga\Module\Topology\Plan\Problems;
use ipl\I18n\Translation;
use ipl\Web\Widget\Tabs;

/**
 * A tab for each plan with its problems, and one to create a plan
 */
final class PlanTabs
{
    use Translation;

    /**
     * @param iterable<Plan> $plans
     * @param array<int, array{critical: int, warning: int}> $problems By plan id, see {@see Problems}
     */
    public function __construct(
        private readonly iterable $plans,
        private readonly array $problems,
        private readonly bool $editable
    ) {
        $this->translationDomain = 'topology';
    }

    /**
     * Adds them to the tabs of the page, those are made by Icinga
     */
    public function addTo(Tabs $tabs): void
    {
        $tabs->disableLegacyExtensions();

        foreach ($this->plans as $plan) {
            $tabs->add((string) $plan->id, [
                'label' => $plan->name,
                'url'   => 'topology?plan=' . $plan->id,
                ...isset($this->problems[$plan->id]) ? $this->badges($plan->name, $this->problems[$plan->id]) : []
            ]);
        }

        if (! $this->editable) {
            return;
        }

        $tabs->add('add', [
            'label'     => '+',
            'title'     => $this->translate('Create plan'),
            'url'       => 'topology/plan/add',
            'tagParams' => ['data-icinga-modal' => true, 'data-no-icinga-ajax' => true]
        ]);
    }

    /**
     * A tab takes no HTML, so the stylesheet draws the badges from the attributes
     *
     * @param array{critical: int, warning: int} $problems
     *
     * @return array{title: string, tagParams: array<string, int>}
     */
    private function badges(string $plan, array $problems): array
    {
        return [
            'title'     => sprintf(
                $this->translate('%s: %d critical, %d other'),
                $plan,
                $problems[Problems::CRITICAL],
                $problems[Problems::WARNING]
            ),
            'tagParams' => array_filter([
                'data-critical' => $problems[Problems::CRITICAL],
                'data-warning'  => $problems[Problems::WARNING]
            ], fn(int $count): bool => $count > 0)
        ];
    }
}
