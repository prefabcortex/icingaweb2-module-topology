<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Forms;

use Icinga\Module\Topology\Common\Form;
use Icinga\Module\Topology\Plan\Snapshot;
use Icinga\Web\Session;
use ipl\Html\Html;
use ipl\Sql\Connection;
use ipl\Web\Common\CsrfCounterMeasure;
use ipl\Web\Widget\Icon;
use ipl\Web\Widget\TimeAgo;

/**
 * @phpstan-import-type Summary from Snapshot
 *
 * The snapshots of a plan, each with a button to restore it
 */
final class SnapshotForm extends Form
{
    use CsrfCounterMeasure;

    /**
     * @param list<Summary> $snapshots
     * @param ?string $session The edit session that restores one
     */
    public function __construct(
        private readonly Connection $db,
        private readonly array $snapshots,
        private readonly ?string $session
    ) {
    }

    protected function assemble(): void
    {
        if ($this->snapshots === []) {
            $this->addHtml(Html::tag('p', $this->translate(
                'No snapshots yet, one is taken before the first change each time the plan is edited.'
            )));

            return;
        }

        $this->addHtml(Html::tag('p', $this->translate(
            'Restoring a snapshot replaces the plan with it, the plan as it is now is saved before.'
        )));
        $rows = [];
        foreach ($this->snapshots as $snapshot) {
            $button = $this->createElement('submitButton', "restore_{$snapshot['id']}", [
                'class' => 'control-button',
                'label' => [new Icon('clock-rotate-left'), $this->translate('Restore')]
            ]);
            $this->registerElement($button);
            $rows[] = Html::tag('tr', [], [
                Html::tag('td', [], new TimeAgo($snapshot['ctime'] / 1000)),
                Html::tag('td', [], $snapshot['username']),
                Html::tag('td', [], implode(', ', [
                    sprintf($this->translatePlural('%d group', '%d groups', $snapshot['groups']), $snapshot['groups']),
                    sprintf(
                        $this->translatePlural('%d element', '%d elements', $snapshot['elements']),
                        $snapshot['elements']
                    ),
                    sprintf(
                        $this->translatePlural('%d connection', '%d connections', $snapshot['connections']),
                        $snapshot['connections']
                    )
                ])),
                Html::tag('td', [], $button)
            ]);
        }

        // Any of the buttons sends the form
        $pressed = $this->getPressedSubmitElement();
        if ($pressed !== null) {
            $this->setSubmitButton($pressed);
        }

        $this->addHtml(Html::tag('table', ['class' => 'common-table'], Html::tag('tbody', [], $rows)));
        $this->addCsrfCounterMeasure(Session::getSession()->getId());
    }

    protected function onSuccess(): void
    {
        $pressed = $this->getPressedSubmitElement();
        if ($pressed === null) {
            return;
        }

        Snapshot::restore(
            $this->db,
            (int) substr((string) $pressed->getName(), strlen('restore_')),
            $this->session
        );
    }
}
