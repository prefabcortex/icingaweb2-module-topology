<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Web\Notification;
use Icinga\Web\Session;
use ipl\Sql\Connection;
use ipl\Validator\InArrayValidator;
use ipl\Web\Common\CsrfCounterMeasure;

/**
 * Takes back the last change of the edit session or makes it again, sent by editor.js
 */
final class UndoForm extends Form
{
    use CsrfCounterMeasure;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-step', 'hidden' => true];

    public function __construct(private readonly Connection $db, private readonly int $id)
    {
    }

    protected function assemble(): void
    {
        $this->addElement('hidden', 'step', [
            'required'   => true,
            'validators' => [new InArrayValidator(['haystack' => ['undo', 'redo'], 'strict' => true])]
        ]);
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        if (Snapshot::undo($this->db, $this->id, $this->session() ?? '', $this->getValue('step') === 'redo')) {
            return;
        }

        // The plan loads next and shows it
        Notification::warning($this->translate(
            'Nothing was changed: the last change is from another edit session. A snapshot takes you back.'
        ));
    }
}
