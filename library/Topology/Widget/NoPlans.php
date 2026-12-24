<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use ipl\Html\Html;
use ipl\Html\HtmlDocument;
use ipl\I18n\Translation;
use ipl\Web\Url;

/**
 * Shown before the first plan is created
 */
final class NoPlans extends HtmlDocument
{
    use Translation;

    public function __construct(private readonly bool $editable)
    {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $this->addHtml(Html::tag('p', $this->translate('No plans configured.')));
        if (! $this->editable) {
            return;
        }

        $this->addHtml(new ModalLink($this->translate('Create plan'), Url::fromPath('topology/plan/add')));
    }
}
