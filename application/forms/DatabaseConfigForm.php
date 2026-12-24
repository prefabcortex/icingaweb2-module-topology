<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Application\Config;
use Icinga\Data\ResourceFactory;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\Form;
use Icinga\Web\Notification;
use Icinga\Web\Session;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Chooses the database resource with the plans, see {@see Database}
 */
final class DatabaseConfigForm extends Form
{
    use CsrfCounterMeasure;

    public function __construct()
    {
        // Without a valid resource, the browser would show the first one as chosen
        $this->populate(['resource' => Database::isConfigured() ? Database::resource() : '']);
    }

    protected function assemble(): void
    {
        /** @var list<string> $resources */
        $resources = ResourceFactory::getResourceConfigs('db')->keys();

        $this->addElement('select', 'resource', [
            'label'           => $this->translate('Database'),
            'description'     => $this->translate('The SQL database resource with the plans, see resources.ini'),
            'options'         => ['' => sprintf(' - %s - ', $this->translate('Please choose'))]
                + array_combine($resources, $resources),
            'disabledOptions' => [''],
            'required'        => true
        ]);
        $this->addElement('submit', 'submit', ['label' => $this->translate('Save Changes')]);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $config = Config::module('topology');
        $config->setSection('database', $this->getValues());
        $config->saveIni();

        Notification::success($this->translate('New configuration has successfully been stored'));
    }
}
