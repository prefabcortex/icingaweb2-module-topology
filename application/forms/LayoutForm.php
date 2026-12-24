<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Saves the positions of a view for everyone, editor.js sends it after a move
 */
final class LayoutForm extends Form
{
    use CsrfCounterMeasure;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-layout', 'hidden' => true];

    /**
     * @param int $plan The plan the user may edit, never taken from what was sent
     */
    public function __construct(private readonly Connection $db, private readonly int $plan)
    {
    }

    protected function assemble(): void
    {
        $this->addElement('hidden', 'view', ['required' => true, 'validators' => [self::viewValidator()]]);
        $this->addElement('hidden', 'positions', [
            'required'   => true,
            'validators' => [self::positionsValidator()]
        ]);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $layout = [
            'plan_id'   => $this->plan,
            'view'      => $this->getValue('view'),
            'positions' => $this->getValue('positions')
        ];
        Snapshot::before($this->db, $this->plan, $this->session());
        $this->db->transaction(function (Connection $db) use ($layout): void {
            $db->delete('layout', ['plan_id = ?' => $layout['plan_id'], 'view = ?' => $layout['view']]);
            $db->insert('layout', $layout);
        });
    }
}
