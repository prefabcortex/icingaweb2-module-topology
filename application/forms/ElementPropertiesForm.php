<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Common\PropertyFields;
use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Module\Topology\Extension\Sections;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\Field;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Model\Element;
use Icinga\Module\Topology\Plan\Value;
use Icinga\Web\Session;
use ipl\Orm\Query;
use ipl\Sql\Connection;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * The properties of an element. Choosing another host loads the form again, to suggest its services first.
 *
 * An element of a type of an extension has only the fields its type names, see {@see ElementType}. Without that
 * extension only its label is left.
 */
final class ElementPropertiesForm extends Form
{
    use CsrfCounterMeasure;
    use PropertyFields;
    use Sections;

    /** @var Query<Host> */
    private readonly Query $hosts;

    /** @var Query<Service> */
    private readonly Query $services;

    /** The type of the element, if an extension has it */
    private readonly ?ElementType $type;

    /** @var array<string, string> The shapes of the extensions, their labels by their names */
    private readonly array $shapes;

    public function __construct(
        private readonly Connection $db,
        private readonly Element $element,
        private readonly Objects $objects
    ) {
        $this->hosts = $objects->hosts();
        $this->services = $objects->services();
        $extensions = Extensions::all();
        $this->type = Extensions::types($extensions)[$element->type ?? ''] ?? null;
        $this->shapes = Extensions::shapes($extensions);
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
        $typed = $this->element->type !== null;
        if ($this->has(Field::Label)) {
            $this->addNameElement('label', [
                'label'    => $this->translate('Label'),
                'class'    => 'autosubmit',
                'required' => ! $typed
            ]);
        }

        if ($this->has(Field::Icon)) {
            $this->addIconElement();
        }

        if ($this->has(Field::Shape)) {
            $this->addShapeElement();
        }

        $host = $this->has(Field::Host) ? $this->getPopulatedValue('host') : null;
        $host = is_string($host) && $host !== '' ? $host : null;
        if ($this->has(Field::Host)) {
            $hosts = [];
            foreach ($this->hosts as $row) {
                $hosts[$row->name] = $row->display_name;
            }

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
        }

        if ($this->has(Field::Values) || $this->has(Field::Trend)) {
            $this->addSection($this->translate('Values'));
        }

        if ($this->has(Field::Values)) {
            $this->addValuesElement('info', $this->translate('Above'), $this->services, $host, Value::MAX_INFO);
            $this->addValuesElement('values', $this->translate('In the box'), $this->services, $host);
        }

        if ($this->has(Field::Trend)) {
            $this->addTrendElements($this->services, $host);
        }

        $this->addSections($this->db, $this->objects, new Item(
            Kind::Element,
            $this->element->id,
            $this->element->label,
            host: $host,
            type: $this->element->type
        ));
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        // Only of the fields it has
        $columns = array_merge(
            $this->has(Field::Label) ? ['label' => $this->value('label')] : [],
            $this->has(Field::Icon) ? ['icon' => $this->nullable('icon')] : [],
            $this->has(Field::Shape) ? ['shape' => $this->value('shape')] : [],
            $this->has(Field::Host)
                ? ['host' => $this->nullable('host'), 'show_address' => $this->value('show_address')]
                : [],
            $this->has(Field::Trend) ? $this->trendColumns() : []
        );

        $this->db->transaction(function (Connection $db) use ($columns): void {
            if ($columns !== []) {
                $db->update('element', $columns, ['id = ?' => $this->element->id]);
            }

            if ($this->has(Field::Values) || $this->has(Field::Trend)) {
                $this->saveValues($db, 'element_id', $this->element->id);
            }

            $this->saveSections($db, $this->element->plan_id);
        });
    }

    /**
     * Whether the properties have a field of the module: all for its own elements
     */
    private function has(Field $field): bool
    {
        return $this->element->type === null || ($this->type?->has($field) ?? $field === Field::Label);
    }

    private function addShapeElement(): void
    {
        $shape = $this->element->shape;
        $options = [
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
            'virtual'  => $this->translate('Virtual (box with a dashed border)'),
            ...$this->shapes
        ];

        $this->addElement('select', 'shape', [
            'label'       => $this->translate('Shape'),
            'class'       => 'autosubmit',
            'description' => $this->translate('A junction is a point where lines meet'),
            // The shape of an extension that is gone stays, drawn as a box
            'options'     => $options + [$shape => $shape]
        ]);
    }
}
