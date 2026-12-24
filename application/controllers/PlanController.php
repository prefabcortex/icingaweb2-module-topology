<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\HandlesForms;
use Icinga\Module\Topology\Forms\PlanForm;
use ipl\Html\Contract\Form as FormContract;
use ipl\Web\Compat\CompatController;
use ipl\Web\Url;

/**
 * Creates plans in a modal
 */
final class PlanController extends CompatController
{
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
}
