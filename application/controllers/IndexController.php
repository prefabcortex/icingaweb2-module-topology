<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Module\Topology\Extension\IcingaReadings;
use Icinga\Module\Topology\Extension\Settings;
use Icinga\Module\Topology\Forms\ActForm;
use Icinga\Module\Topology\Forms\LayoutForm;
use Icinga\Module\Topology\Graph\Graph;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\Problems;
use Icinga\Module\Topology\Plan\States;
use Icinga\Module\Topology\Plan\View;
use Icinga\Module\Topology\Widget\Edit\Editor;
use Icinga\Module\Topology\Widget\EmptyPlan;
use Icinga\Module\Topology\Widget\NoPlans;
use Icinga\Module\Topology\Widget\PlanControls;
use Icinga\Module\Topology\Widget\PlanTabs;
use Icinga\Module\Topology\Widget\Setup;
use Icinga\Module\Topology\Widget\TopologyPlan;
use Icinga\Web\Notification;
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
        $readings = new IcingaReadings($objects);
        $access = Access::ofUser();
        $creates = $this->hasPermission(Access::EDIT_PERMISSION);

        $plans = $this->visiblePlans();
        $problems = (new Problems($db, $objects, $readings))->count();
        (new PlanTabs($plans, $problems, $creates))->addTo($this->getTabs());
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
        $plan = Plan::load($db, $model->id, $model->name);
        $extensions = Extensions::all();
        $types = Extensions::types($extensions);
        // Not in the edit mode, it shows only what is saved
        $buttons = $edit ? [] : Extensions::buttons($extensions);
        $on = array_values(array_filter(
            array_keys($buttons),
            fn(string $name): bool => (bool) $this->params->get($name)
        ));

        $this->addControl(new PlanControls($plan, $view, $saved, $url, $editable, $edit, $buttons, $on));
        if ($edit) {
            $this->addContent(new Editor($db, $objects, $model->id, $plan, $view, $types));
        } else {
            // A reload would end what is being arranged
            $this->setAutorefreshInterval(10);
        }

        if ($plan->elements === [] && ! $edit) {
            $this->addContent(new EmptyPlan($url, $editable));

            return;
        }

        $states = States::load($objects, $plan, $view->worst);
        $readings->add($states->services);
        $items = Graph::of($plan, $states, $types);
        $added = $extensions === [] ? ['failed' => [], 'actions' => [], 'contents' => []] : Extensions::decorate(
            $extensions,
            $plan,
            $items,
            Settings::ofPlan($db, $plan),
            $readings
        );
        // Who edits the plan can do something about it
        foreach ($edit ? $added['failed'] : [] as $module) {
            Notification::error(sprintf(
                $this->translate('The extension %s failed, see the log of Icinga Web'),
                $module
            ));
        }

        if (! $edit && array_filter($items, fn(GraphItem $item): bool => $item->isButton()) !== []) {
            $this->addContent((new ActForm())->setAction(Url::fromPath('topology/element/act')->getAbsoluteUrl()));
        }

        $this->addContent(new TopologyPlan(
            $model->id,
            $model->name,
            $items,
            $plan->layouts,
            $view,
            $saved,
            $edit,
            $added['actions'],
            Extensions::scriptNames(Extensions::scripts($extensions)),
            $on,
            $added['contents']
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
