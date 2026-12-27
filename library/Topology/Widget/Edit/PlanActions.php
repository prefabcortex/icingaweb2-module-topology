<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget\Edit;

use Icinga\Module\Topology\Widget\ModalLink;
use ipl\Html\HtmlDocument;
use ipl\I18n\Translation;
use ipl\Web\Url;

/**
 * What can be done with a whole plan, below its properties
 */
final class PlanActions extends HtmlDocument
{
    use Translation;

    /**
     * @param int $id The id of the plan
     */
    public function __construct(private readonly int $id)
    {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $plan = ['plan' => $this->id];

        $this->addHtml(
            (new ModalLink($this->translate('Copy plan'), Url::fromPath('topology/plan/copy', $plan), 'copy'))
                ->setAttribute('class', 'button-link'),
            (new ModalLink($this->translate('Delete plan'), Url::fromPath('topology/plan/delete', $plan), 'trash'))
                ->setAttribute('class', 'button-link btn-remove')
        );
    }
}
