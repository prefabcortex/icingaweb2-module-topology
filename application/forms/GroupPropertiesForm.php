<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Common\PropertyFields;
use Icinga\Module\Topology\Model\ElementGroup;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Web\Common\CsrfCounterMeasure;

final class GroupPropertiesForm extends Form
{
    use CsrfCounterMeasure;
    use PropertyFields;

    public function __construct(private readonly Connection $db, private readonly ElementGroup $group)
    {
        $this->populate(['label' => $group->label, 'icon' => $group->icon]);
    }

    protected function assemble(): void
    {
        $this->addNameElement('label', [
            'label'    => $this->translate('Label'),
            'class'    => 'autosubmit',
            'required' => true
        ]);
        $this->addIconElement();
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $this->db->update('element_group', [
            'label' => $this->value('label'),
            'icon'  => $this->nullable('icon')
        ], ['id = ?' => $this->group->id]);
    }
}
