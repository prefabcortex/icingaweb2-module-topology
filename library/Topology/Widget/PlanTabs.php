<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use Icinga\Module\Topology\Model\Plan;
use ipl\Web\Widget\Tabs;

/**
 * A tab for each plan
 */
final readonly class PlanTabs
{
    /**
     * @param iterable<Plan> $plans
     */
    public function __construct(private iterable $plans)
    {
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
                'url'   => 'topology?plan=' . $plan->id
            ]);
        }
    }
}
