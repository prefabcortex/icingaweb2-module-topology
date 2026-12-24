<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Web\Controller;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Graph\Graph;
use Icinga\Module\Topology\Model\Plan as PlanModel;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\Problems;
use Icinga\Module\Topology\Plan\States;
use Icinga\Module\Topology\Plan\View;
use Icinga\Module\Topology\Widget\PlanControls;
use Icinga\Module\Topology\Widget\PlanTabs;
use Icinga\Module\Topology\Widget\Setup;
use Icinga\Module\Topology\Widget\TopologyPlan;
use ipl\Html\Html;
use ipl\Web\Url;

final class IndexController extends Controller
{
    public function indexAction(): void
    {
        $this->setTitle($this->translate('Topology'));
        if (! Database::isConfigured()) {
            $this->addContent(new Setup(Database::resource()));

            return;
        }

        $db = Database::get();
        $objects = new Objects($this->getDb());

        $plans = PlanModel::all($db);
        (new PlanTabs($plans, (new Problems($db, $objects))->count()))->addTo($this->getTabs());
        if ($plans === []) {
            $this->addContent(Html::tag('p', $this->translate('No plans configured.')));

            return;
        }

        $id = filter_var($this->params->get('plan') ?? array_key_first($plans), FILTER_VALIDATE_INT);
        $model = $id === false ? null : $plans[$id] ?? null;
        if ($model === null) {
            $this->httpNotFound($this->translate('Unknown plan'));
        }

        $this->setTitle($model->name);
        $this->getTabs()->activate((string) $model->id);

        $url = Url::fromRequest();
        $saved = View::saved($model);
        $view = $saved->with(array_combine(View::PARAMS, array_map($this->params->get(...), View::PARAMS)));
        $plan = Plan::load($db, $model->id);

        $this->addControl(new PlanControls($plan, $view, $saved, $url));
        $this->setAutorefreshInterval(10);
        $this->addContent(new TopologyPlan(
            $model->id,
            $model->name,
            Graph::of($plan, States::load($objects, $plan, $view->worst)),
            $plan->layouts,
            $view,
            $saved
        ));
    }
}
