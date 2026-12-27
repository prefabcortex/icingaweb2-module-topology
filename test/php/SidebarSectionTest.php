<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Widget;

use Icinga\Module\Topology\Widget\SidebarSection;
use ipl\Html\Html;
use PHPUnit\Framework\TestCase;

final class SidebarSectionTest extends TestCase
{
    public function testASectionHasItsContentBelowAHeadingThatFoldsIt(): void
    {
        $html = (new SidebarSection('add', 'Add', false, Html::tag('p', 'Drag one')))->render();

        self::assertMatchesRegularExpression(
            '~^<section class="topology-section ?" data-section="add"><h3><button type="button"'
            . ' aria-expanded="true">Add<i [^>]+></i></button></h3><p>Drag one</p></section>$~',
            $html
        );
    }

    public function testASectionCanBeFoldedWhenTheEditModeStarts(): void
    {
        $html = (new SidebarSection('plan', 'Plan', true))->render();

        self::assertStringContainsString('class="topology-section folded"', $html);
        self::assertStringContainsString('aria-expanded="false"', $html);
    }
}
