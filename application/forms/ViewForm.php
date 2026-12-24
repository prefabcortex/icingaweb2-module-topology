<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Validator\InArrayValidator;
use ipl\Validator\RegexMatchValidator;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Saves how the plan is shown for everyone, topology.js sends it in the edit mode when the view changes.
 * The fields are named and valued like the parameters of the URL.
 */
final class ViewForm extends Form
{
    use CsrfCounterMeasure;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-view', 'hidden' => true];

    public function __construct(private readonly Connection $db, private readonly int $id)
    {
    }

    protected function assemble(): void
    {
        $choices = [
            'worst'     => ['0', '1'],
            'focus'     => ['0', '1'],
            'highlight' => ['0', '1'],
            'lines'     => ['curved', 'straight', 'angular'],
            'direction' => ['right', 'down']
        ];
        foreach ($choices as $name => $values) {
            $this->addElement('hidden', $name, [
                'required'   => true,
                'validators' => [new InArrayValidator(['haystack' => $values, 'strict' => true])]
            ]);
        }

        $this->addElement('hidden', 'collapse', ['validators' => [new RegexMatchValidator('/^\d+(,\d+)*$/')]]);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $collapse = $this->getValue('collapse');
        Snapshot::before($this->db, $this->id, $this->session());
        $this->db->update('plan', [
            'worst'      => $this->getValue('worst') === '1' ? 'y' : 'n',
            'focus'      => $this->getValue('focus') === '1' ? 'y' : 'n',
            'highlight'  => $this->getValue('highlight') === '1' ? 'y' : 'n',
            'line_style' => $this->getValue('lines'),
            'direction'  => $this->getValue('direction'),
            'collapse'   => $collapse === '' ? null : $collapse
        ], ['id = ?' => $this->id]);
    }
}
