<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Common\PropertyFields;
use Icinga\Module\Topology\Extension\Sections;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Model\Connection as ConnectionModel;
use Icinga\Module\Topology\Plan\Value;
use Icinga\Web\Session;
use ipl\Orm\Query;
use ipl\Sql\Connection;
use ipl\Stdlib\Filter;
use ipl\Validator\CallbackValidator;
use ipl\Web\Common\CsrfCounterMeasure;
use ipl\Web\Url;

final class ConnectionPropertiesForm extends Form
{
    use CsrfCounterMeasure;
    use PropertyFields;
    use Sections;

    /** @var Query<Service> */
    private readonly Query $services;

    public function __construct(
        private readonly Connection $db,
        private readonly ConnectionModel $connection,
        private readonly Objects $objects
    ) {
        $this->services = $objects->services();
        $this->populate([
            'label'     => $connection->label,
            'service'   => $connection->service,
            'trend'     => $connection->trend,
            'trend_max' => $connection->trend_max,
            ...self::storedValues($db, 'connection_id', $connection->id)
        ]);
    }

    protected function assemble(): void
    {
        $this->addNameElement('label', ['label' => $this->translate('Label'), 'class' => 'autosubmit']);
        $this->addElement('suggestion', 'service', [
            'label'          => $this->translate('Service'),
            // A chosen suggestion loads the form again, to suggest its host first in the fields below
            'data-auto-submit' => true,
            'description'    => $this->translate('Its state colors the line, as host!service'),
            'placeholder'    => $this->translate('Type to search, host!service'),
            'suggestionsUrl' => Url::fromPath(
                'topology/suggest/service',
                ['showCompact' => true, '_disableLayout' => 1]
            ),
            'validators'     => [new CallbackValidator(function (mixed $value, CallbackValidator $validator): bool {
                if (! is_string($value) || $value === '' || $this->service($value) instanceof Service) {
                    return true;
                }

                $validator->addMessage($this->translate('There is no such service'));

                return false;
            })]
        ]);
        // The host of the service is suggested first
        $service = $this->getPopulatedValue('service');
        $host = is_string($service) ? Value::parse($service)?->host : null;
        $this->addSection($this->translate('Values'));
        $this->addValuesElement('values', $this->translate('At the label'), $this->services, $host);
        $this->addTrendElements($this->services, $host);
        $this->addSections($this->db, $this->objects, new Item(
            Kind::Connection,
            $this->connection->id,
            $this->connection->label ?? '',
            service: is_string($service) && $service !== '' ? $service : null
        ));
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $this->db->transaction(function (Connection $db): void {
            $db->update('connection', [
                'label'   => $this->nullable('label'),
                'service' => $this->nullable('service'),
                ...$this->trendColumns()
            ], ['id = ?' => $this->connection->id]);
            $this->saveValues($db, 'connection_id', $this->connection->id);
            $this->saveSections($db, $this->connection->plan_id);
        });
    }

    private function service(string $name): ?Service
    {
        [$host, $service] = explode('!', $name, 2) + [1 => ''];

        return (clone $this->services)->filter(Filter::all(
            Filter::equal('host.name', $host),
            Filter::equal('name', $service)
        ))->first();
    }
}
