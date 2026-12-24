<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Common\PropertyFields;
use Icinga\Module\Topology\Extension\Sections;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Model\ElementGroup;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Web\Common\CsrfCounterMeasure;

final class GroupPropertiesForm extends Form
{
    use CsrfCounterMeasure;
    use PropertyFields;
    use Sections;

    public function __construct(
        private readonly Connection $db,
        private readonly ElementGroup $group,
        private readonly Objects $objects
    ) {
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
        $this->addSections($this->db, $this->objects, new Item(Kind::Group, $this->group->id, $this->group->label));
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $this->db->transaction(function (Connection $db): void {
            $db->update('element_group', [
                'label' => $this->value('label'),
                'icon'  => $this->nullable('icon')
            ], ['id = ?' => $this->group->id]);
            $this->saveSections($db, $this->group->plan_id);
        });
    }
}
