<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Topology\Plan\View;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public function testWithoutParametersItStaysAsSaved(): void
    {
        $none = array_fill_keys(View::PARAMS, null);

        self::assertEquals($this->saved(), $this->saved()->with($none));
        self::assertEquals($this->saved(), $this->saved()->with([]));
    }

    public function testTheUrlWins(): void
    {
        $view = $this->saved()->with([
            'worst'     => '0',
            'focus'     => '1',
            'lines'     => 'angular',
            'direction' => 'down',
            'collapse'  => '4,5'
        ]);

        self::assertEquals(new View(false, true, false, 'angular', 'down', [4, 5]), $view);
    }

    public function testAnUnknownValueIsLeftOut(): void
    {
        self::assertEquals($this->saved(), $this->saved()->with(['lines' => 'zigzag', 'direction' => 'up']));
    }

    public function testAnEmptyListExpandsAllGroups(): void
    {
        self::assertSame([], $this->saved()->with(['collapse' => ''])->collapse);
    }

    public function testTheParametersGiveTheSameViewAgain(): void
    {
        $other = new View(false, true, true, 'straight', 'down', []);

        self::assertEquals($this->saved(), $other->with($this->saved()->toParams()));
    }

    private function saved(): View
    {
        return new View(true, false, false, 'curved', 'right', [2, 3]);
    }
}
