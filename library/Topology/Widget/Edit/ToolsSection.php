<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget\Edit;

use Icinga\Module\Topology\Tests\Widget\Edit\ToolsSectionTest;
use ipl\Html\BaseHtmlElement;
use ipl\Html\Html;
use ipl\Html\ValidHtml;
use ipl\Web\Widget\Icon;

/**
 * A part of the tools below its heading. A click on the heading folds it, see sidebar.js.
 * @see ToolsSectionTest
 */
final class ToolsSection extends BaseHtmlElement
{
    /** @var string */
    protected $tag = 'section';

    /** @var list<ValidHtml> */
    private readonly array $content;

    /**
     * @param string $name sidebar.js keeps by it which sections are folded
     * @param bool $folded Whether it is folded when the edit mode starts
     */
    public function __construct(
        private readonly string $name,
        private readonly string $title,
        private readonly bool $folded,
        ValidHtml ...$content
    ) {
        $this->content = array_values($content);
    }

    protected function assemble(): void
    {
        $this->addAttributes([
            'class'        => ['topology-section', $this->folded ? 'folded' : null],
            'data-section' => $this->name
        ]);
        $this->addHtml(
            Html::tag('h3', Html::tag(
                'button',
                ['type' => 'button', 'aria-expanded' => $this->folded ? 'false' : 'true'],
                [$this->title, new Icon('angle-down')]
            )),
            ...$this->content
        );
    }
}
