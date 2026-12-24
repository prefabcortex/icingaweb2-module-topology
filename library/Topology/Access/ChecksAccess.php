<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Access;

use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Model\Plan;

/**
 * The access checks of the controllers: which plans the user sees, and which plan or row they may change
 *
 * Icinga Web itself checks the access to the module before a controller runs. Everything else is checked here, and
 * an action calls one of these methods before it does anything with a plan.
 */
trait ChecksAccess
{
    /**
     * All plans the user may see, by id
     *
     * @return array<int, Plan>
     */
    private function visiblePlans(): array
    {
        $access = Access::ofUser();

        return array_filter(Plan::all(Database::get()), fn(Plan $plan): bool => $access->sees($plan->name));
    }
}
