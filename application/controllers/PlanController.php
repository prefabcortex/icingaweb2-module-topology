<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Icingadb\Common\Backend;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Access\ChecksAccess;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Forms\PlanDeleteForm;
use Icinga\Module\Topology\Forms\PlanForm;
use Icinga\Module\Topology\Forms\SnapshotForm;
use Icinga\Module\Topology\Forms\UndoForm;
use Icinga\Module\Topology\Forms\ViewForm;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Module\Topology\Widget\Edit\PlanActions;
use ipl\Html\Contract\Form as FormContract;
use ipl\Web\Compat\CompatController;
use ipl\Web\Url;

/**
 * Creates, copies and deletes plans and restores snapshots, each in a modal, renames plans beside the plan and saves
 * how they are shown
 */
final class PlanController extends CompatController
{
    use ChecksAccess;
    use HandlesForms;

    public function addAction(): void
    {
        $this->assertPermission(Access::EDIT_PERMISSION);

        $this->setTitle($this->translate('Create plan'));
        $this->show((new PlanForm(Database::get()))->on(
            FormContract::ON_SUBMIT,
            fn(PlanForm $form) => $this->redirectNow(Url::fromPath('topology', ['plan' => $form->getId()]))
        ));
    }

    public function editAction(): void
    {
        $plan = $this->editablePlan();

        $this->heading($this->translate('Plan'));
        $this->show(PlanForm::rename(Database::get(), $plan, new Objects(Backend::getDb()))->on(
            FormContract::ON_SENT,
            function (PlanForm $form) use ($plan): void {
                // The name is not part of a snapshot, so renaming cannot be undone
                if ($form->getValue('name') !== $plan->name) {
                    return;
                }

                $this->snapshotBefore($plan->id);
            }
        ));
        $this->addContent(new PlanActions($plan->id));
    }

    public function copyAction(): void
    {
        $plan = $this->editablePlan();

        $this->setTitle($this->translate('Copy plan'));
        $this->show(PlanForm::copy(Database::get(), $plan)->on(
            FormContract::ON_SUBMIT,
            fn(PlanForm $form): never => $this->leaveTo(Url::fromPath('topology', ['plan' => $form->getId()]))
        ));
    }

    public function deleteAction(): void
    {
        $plan = $this->editablePlan();

        $this->setTitle($this->translate('Delete plan'));
        $this->show((new PlanDeleteForm(Database::get(), $plan))->on(
            FormContract::ON_SUBMIT,
            fn(): never => $this->leaveTo(Url::fromPath('topology'))
        ));
    }

    public function snapshotsAction(): void
    {
        $plan = $this->editablePlan();
        $db = Database::get();

        $this->setTitle($this->translate('Snapshots'));
        $this->show((new SnapshotForm($db, Snapshot::of($db, $plan->id), $this->editSession()))->on(
            FormContract::ON_SUBMIT,
            fn() => $this->redirectNow(Url::fromPath('topology', ['plan' => $plan->id, 'edit' => 1]))
        ));
    }

    /**
     * Saves how the plan is shown, sent by topology.js in the edit mode, see {@see ViewForm}
     */
    public function viewAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new ViewForm(Database::get(), $plan->id), 'Invalid view');
    }

    /**
     * Takes back the last change or makes it again, sent by editor.js, see {@see UndoForm}
     */
    public function undoAction(): void
    {
        $plan = $this->editablePlan();

        $this->saveAndAnswer(new UndoForm(Database::get(), $plan->id), 'Invalid step');
    }

    /**
     * Shows another plan. The modal was opened from the properties, a plain redirect would load the plan into them.
     */
    private function leaveTo(Url $url): never
    {
        $this->rerenderLayout();
        $this->redirectNow($url);
    }
}
