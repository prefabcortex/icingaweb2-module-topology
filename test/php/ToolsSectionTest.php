<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Widget\Edit;

use Icinga\Module\Topology\Widget\Edit\ToolsSection;
use ipl\Html\Html;
use PHPUnit\Framework\TestCase;

final class ToolsSectionTest extends TestCase
{
    public function testASectionHasItsContentBelowAHeadingThatFoldsIt(): void
    {
        $html = (new ToolsSection('add', 'Add', false, Html::tag('p', 'Drag one')))->render();

        self::assertMatchesRegularExpression(
            '~^<section class="topology-section ?" data-section="add"><h3><button type="button"'
            . ' aria-expanded="true">Add<i [^>]+></i></button></h3><p>Drag one</p></section>$~',
            $html
        );
    }

    public function testASectionCanBeFoldedWhenTheEditModeStarts(): void
    {
        $html = (new ToolsSection('plan', 'Plan', true))->render();

        self::assertStringContainsString('class="topology-section folded"', $html);
        self::assertStringContainsString('aria-expanded="false"', $html);
    }
}
