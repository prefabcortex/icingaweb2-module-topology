<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Model\Plan;
use Icinga\Web\Session;
use ipl\Html\Html;
use ipl\Sql\Connection;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Asks before a plan is deleted
 */
final class PlanDeleteForm extends Form
{
    use CsrfCounterMeasure;

    public function __construct(private readonly Connection $db, private readonly Plan $plan)
    {
    }

    protected function assemble(): void
    {
        $this->addHtml(Html::tag('p', sprintf(
            $this->translate('Delete the plan "%s" with all its groups, elements and connections?'),
            $this->plan->name
        )));
        $this->addElement('submit', 'submit', ['label' => $this->translate('Delete plan'), 'class' => 'btn-remove']);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $this->db->delete('plan', ['id = ?' => $this->plan->id]);
    }
}
