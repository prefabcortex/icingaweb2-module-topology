<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use Icinga\Module\Topology\Plan\View;
use ipl\Html\BaseHtmlElement;
use ipl\Html\Html;
use ipl\I18n\Translation;
use ipl\Web\Url;
use ipl\Web\Widget\Icon;
use ipl\Web\Widget\Link;

/**
 * A plan without elements: how to start, with a way into the edit mode
 */
final class EmptyPlan extends BaseHtmlElement
{
    use Translation;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-empty'];

    /** @var string */
    protected $tag = 'div';

    /**
     * @param Url $url The URL of the page
     */
    public function __construct(private readonly Url $url, private readonly bool $editable)
    {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $this->addHtml(
            new Icon('diagram-project'),
            Html::tag('h2', $this->translate('This plan is still empty')),
            Html::tag('p', $this->editable
                ? $this->translate('In the edit mode, drag your hosts onto the plan, then connect and group them.')
                : $this->translate('Someone allowed to edit plans has to fill it first.'))
        );

        if (! $this->editable) {
            return;
        }

        $this->addHtml(new Link(
            [new Icon('pen-to-square'), $this->translate('Start editing')],
            $this->url->getUrlWithout(View::PARAMS)->with('edit', 1),
            ['class' => 'topology-start']
        ));
    }
}
