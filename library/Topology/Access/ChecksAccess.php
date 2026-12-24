<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Access;

use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Model\Plan;
use ipl\Orm\Model;
use ipl\Stdlib\Filter;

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

    /**
     * The plan with this id, null if there is none or the user may not see it
     */
    private function planIfVisible(int $id): ?Plan
    {
        $plan = Plan::on(Database::get())->filter(Filter::equal('id', $id))->first();

        return $plan !== null && Access::ofUser()->sees($plan->name) ? $plan : null;
    }

    /**
     * The plan of the parameter "plan", only for those who may edit it
     *
     * This is the access check of every action that changes a plan, so it is their first line. It ends the request
     * if the user has no {@see Access::EDIT_PERMISSION}, if there is no such plan, or if the roles of the user do
     * not let them see and edit it. What it returns is the only plan the action may use from then on.
     */
    private function editablePlan(): Plan
    {
        $this->assertPermission(Access::EDIT_PERMISSION);
        $id = filter_var($this->params->get('plan'), FILTER_VALIDATE_INT);
        $plan = $id === false ? null : Plan::on(Database::get())->filter(Filter::equal('id', $id))->first();
        if ($plan === null || ! Access::ofUser()->edits($plan->name)) {
            $this->httpNotFound($this->translate('Unknown plan'));
        }

        return $plan;
    }

    /**
     * The row of the parameter "id" in the plan of the parameter "plan", only for those who may edit that plan
     *
     * Checks the access like {@see self::editablePlan()}, and a row of another plan is not found.
     *
     * @template T of Model
     *
     * @param class-string<T> $model
     *
     * @return T
     */
    private function editableRow(string $model): Model
    {
        $plan = $this->editablePlan()->id;
        $id = filter_var($this->params->getRequired('id'), FILTER_VALIDATE_INT);
        $row = $id === false ? null : $model::on(Database::get())
            ->filter(Filter::all(Filter::equal('id', $id), Filter::equal('plan_id', $plan)))
            ->first();
        if ($row === null) {
            $this->httpNotFound($this->translate('Not found'));
        }

        return $row;
    }
}
