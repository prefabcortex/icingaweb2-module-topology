<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Application\Logger;
use Icinga\Exception\Http\HttpException;
use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Module\Topology\Extension\IcingaReadings;
use Icinga\Module\Topology\Extension\Settings;
use Icinga\Module\Topology\Forms\ActForm;
use Icinga\Module\Topology\Forms\EditForm;
use Icinga\Module\Topology\Forms\ElementForm;
use Icinga\Module\Topology\Forms\ElementPropertiesForm;
use Icinga\Module\Topology\Graph\Graph;
use Icinga\Module\Topology\Model\Element;
use Icinga\Module\Topology\Model\Plan as PlanModel;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\States;
use Icinga\Web\Notification;
use ipl\Html\Contract\Form as FormContract;
use ipl\Stdlib\Filter;
use Throwable;

final class ElementController extends Controller
{
    use ChecksAccess;
    use HandlesForms;

    /**
     * Adds the element of a host or tool dropped on the plan, see {@see ElementForm}
     */
    public function addAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new ElementForm(
            Database::get(),
            $plan->id,
            new Objects($this->getDb()),
            Extensions::types(Extensions::all())
        ), 'Invalid element');
    }

    /**
     * Connects, groups, moves or deletes what is marked, see {@see EditForm}
     */
    public function changeAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new EditForm(Database::get(), $plan->id), 'Invalid edit');
    }

    /**
     * Does what a click on an element of an extension does, see {@see ActForm}. For all who see the plan: the
     * extension decides what this user may do.
     */
    public function actAction(): void
    {
        $form = (new ActForm())->handleRequest($this->getServerRequest());
        if (! $form->hasBeenSubmitted() || ! $form->isValid()) {
            $this->httpBadRequest('Invalid action');
        }

        $db = Database::get();
        $id = $form->elementId();
        $row = Element::on($db)->filter(Filter::equal('id', $id))->first();
        $model = $row === null ? null : $this->planIfVisible($row->plan_id);
        if (! $model instanceof PlanModel) {
            $this->httpNotFound($this->translate('Not found'));
        }

        $extensions = Extensions::all();
        $plan = Plan::load($db, $model->id, $model->name);
        $objects = new Objects($this->getDb());
        $states = States::load($objects, $plan, false);
        $items = Graph::of($plan, $states, Extensions::types($extensions));
        $settings = Settings::ofPlan($db, $plan);
        $readings = new IcingaReadings($objects);
        try {
            $offered = Extensions::act(
                $extensions,
                $plan,
                $items,
                $settings,
                $readings,
                $plan->elements[$id],
                $form->actionName()
            );
        } catch (Throwable $throwable) {
            $module = explode('-', (string) $row->type)[0];
            Logger::error('The extension %s of the topology module failed: %s', $module, $throwable);
            Notification::error(sprintf(
                $this->translate('The extension %s failed, see the log of Icinga Web'),
                $module
            ));
            $offered = true;
        }

        if (! $offered) {
            throw new HttpException(403, 'Not allowed');
        }

        $this->getResponse()->json()->setSuccessData(Notification::getInstance()->popMessages())->sendResponse();
    }

    public function editAction(): void
    {
        $element = $this->editableRow(Element::class);

        $this->heading($this->translate('Element'));
        $this->show((new ElementPropertiesForm(Database::get(), $element, new Objects($this->getDb())))->on(
            FormContract::ON_SENT,
            fn() => $this->snapshotBefore($element->plan_id)
        ));
    }
}
