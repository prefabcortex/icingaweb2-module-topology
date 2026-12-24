<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Forms\LayoutForm;
use Icinga\Module\Topology\Graph\Graph;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\Problems;
use Icinga\Module\Topology\Plan\States;
use Icinga\Module\Topology\Plan\View;
use Icinga\Module\Topology\Widget\Editor;
use Icinga\Module\Topology\Widget\EmptyPlan;
use Icinga\Module\Topology\Widget\NoPlans;
use Icinga\Module\Topology\Widget\PlanControls;
use Icinga\Module\Topology\Widget\PlanTabs;
use Icinga\Module\Topology\Widget\Setup;
use Icinga\Module\Topology\Widget\TopologyPlan;
use ipl\Web\Url;

final class IndexController extends Controller
{
    use ChecksAccess;
    use HandlesForms;

    public function indexAction(): void
    {
        $this->setTitle($this->translate('Topology'));
        if (! Database::isConfigured()) {
            $this->addContent(new Setup(Database::resource()));

            return;
        }

        $db = Database::get();
        $objects = new Objects($this->getDb());
        $access = Access::ofUser();
        $creates = $this->hasPermission(Access::EDIT_PERMISSION);

        $plans = $this->visiblePlans();
        (new PlanTabs($plans, (new Problems($db, $objects))->count(), $creates))->addTo($this->getTabs());
        if ($plans === []) {
            $this->addContent(new NoPlans($creates));

            return;
        }

        $id = filter_var($this->params->get('plan') ?? array_key_first($plans), FILTER_VALIDATE_INT);
        $model = $id === false ? null : $plans[$id] ?? null;
        if ($model === null) {
            $this->httpNotFound($this->translate('Unknown plan'));
        }

        $editable = $access->edits($model->name);
        $this->setTitle($model->name);
        $this->getTabs()->activate((string) $model->id);

        $url = Url::fromRequest();
        $edit = $editable && (bool) $this->params->get('edit');
        $saved = View::saved($model);
        $view = $saved->with(array_combine(View::PARAMS, array_map($this->params->get(...), View::PARAMS)));
        $plan = Plan::load($db, $model->id);

        $this->addControl(new PlanControls($plan, $view, $saved, $url, $editable, $edit));
        if ($edit) {
            $this->addContent(new Editor($db, $objects, $model->id, $plan, $view));
        } else {
            // A reload would end what is being arranged
            $this->setAutorefreshInterval(10);
        }

        if ($plan->elements === [] && ! $edit) {
            $this->addContent(new EmptyPlan($url, $editable));

            return;
        }

        $this->addContent(new TopologyPlan(
            $model->id,
            $model->name,
            Graph::of($plan, States::load($objects, $plan, $view->worst)),
            $plan->layouts,
            $view,
            $saved,
            $edit
        ));
    }

    /**
     * Saves the positions of a view, sent by editor.js, see {@see LayoutForm}
     */
    public function layoutAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new LayoutForm(Database::get(), $plan->id), 'Invalid layout');
    }
}
