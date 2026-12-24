<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Common\PropertyFields;
use Icinga\Module\Topology\Model\Element;
use Icinga\Module\Topology\Plan\Value;
use Icinga\Web\Session;
use ipl\Orm\Query;
use ipl\Sql\Connection;
use ipl\Web\Common\CsrfCounterMeasure;

// Choosing another host loads the form again, to suggest its services first
final class ElementPropertiesForm extends Form
{
    use CsrfCounterMeasure;
    use PropertyFields;

    /** @var Query<Host> */
    private readonly Query $hosts;

    /** @var Query<Service> */
    private readonly Query $services;

    public function __construct(private readonly Connection $db, private readonly Element $element, Objects $objects)
    {
        $this->hosts = $objects->hosts();
        $this->services = $objects->services();
        $this->populate([
            'label'        => $element->label,
            'icon'         => $element->icon,
            'shape'        => $element->shape,
            'host'         => $element->host,
            'show_address' => $element->show_address,
            'trend'        => $element->trend,
            'trend_max'    => $element->trend_max,
            ...self::storedValues($db, 'element_id', $element->id)
        ]);
    }

    protected function assemble(): void
    {
        $hosts = [];
        foreach ($this->hosts as $host) {
            $hosts[$host->name] = $host->display_name;
        }

        $this->addNameElement('label', [
            'label'    => $this->translate('Label'),
            'class'    => 'autosubmit',
            'required' => true
        ]);
        $this->addIconElement();
        $this->addElement('select', 'shape', [
            'label'       => $this->translate('Shape'),
            'class'       => 'autosubmit',
            'description' => $this->translate('A junction is a point where lines meet'),
            'options'     => [
                'box'      => $this->translate('Box'),
                'junction' => $this->translate('Junction'),
                'ellipse'  => $this->translate('Ellipse'),
                'hexagon'  => $this->translate('Hexagon'),
                'diamond'  => $this->translate('Diamond'),
                'cloud'    => $this->translate('Cloud'),
                'database' => $this->translate('Database'),
                'queue'    => $this->translate('Queue'),
                'stack'    => $this->translate('Stack'),
                'shield'   => $this->translate('Shield'),
                'document' => $this->translate('Document'),
                'virtual'  => $this->translate('Virtual (box with a dashed border)')
            ]
        ]);
        $this->addSection($this->translate('Host'));
        $this->addElement('select', 'host', [
            'label'   => $this->translate('Host'),
            'class'   => 'autosubmit',
            'options' => ['' => $this->translate('None')] + $hosts
        ]);
        $this->addElement('checkbox', 'show_address', [
            'label'       => $this->translate('Show address'),
            'class'       => 'autosubmit',
            'description' => $this->translate('Shows the address of the host under the label')
        ]);

        $host = $this->getPopulatedValue('host');
        $host = is_string($host) && $host !== '' ? $host : null;
        $this->addSection($this->translate('Values'));
        $this->addValuesElement('info', $this->translate('Above'), $this->services, $host, Value::MAX_INFO);
        $this->addValuesElement('values', $this->translate('In the box'), $this->services, $host);
        $this->addTrendElements($this->services, $host);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $this->db->transaction(function (Connection $db): void {
            $db->update('element', [
                'label'        => $this->value('label'),
                'icon'         => $this->nullable('icon'),
                'shape'        => $this->value('shape'),
                'host'         => $this->nullable('host'),
                'show_address' => $this->value('show_address'),
                ...$this->trendColumns()
            ], ['id = ?' => $this->element->id]);
            $this->saveValues($db, 'element_id', $this->element->id);
        });
    }
}
