<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Hook;

use Icinga\Module\Topology\Hook\V1\Color;
use Icinga\Module\Topology\Hook\V1\LineStyle;
use Icinga\Module\Topology\Hook\V1\Look;
use Icinga\Module\Topology\Hook\V1\Reading;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class LookTest extends TestCase
{
    public function testALookWithNothingSetIsEmpty(): void
    {
        self::assertTrue((new Look())->isEmpty());
        self::assertSame([], (new Look())->jsonSerialize());
    }

    public function testOnlyWhatIsSetIsSent(): void
    {
        $look = (new Look())->opacity(0.4)->background(Color::Red)->line(LineStyle::Dashed)->flow(0.8, true);

        self::assertFalse($look->isEmpty());
        self::assertSame(
            ['opacity' => 0.4, 'background' => 'red', 'line' => 'dashed', 'flow' => 0.8, 'reverse' => true],
            $look->jsonSerialize()
        );
        self::assertSame(['flow' => 0.0], (new Look())->flow(0)->jsonSerialize());
    }

    public function testTheLineHasAColorAWidthAndCanPulse(): void
    {
        $look = (new Look())->lineColor(Color::Purple)->lineWidth(5)->pulse(0.25);

        self::assertSame(['lineColor' => 'purple', 'lineWidth' => 5, 'pulse' => 0.25], $look->jsonSerialize());
        self::assertSame(['lineWidth' => 8, 'pulse' => 0.5], (new Look())->lineWidth(99)->pulse()->jsonSerialize());
        self::assertSame(['lineWidth' => 1], (new Look())->lineWidth(0)->jsonSerialize());
        self::assertSame(
            ['lineColor' => 'red', 'lineWidth' => 5, 'pulse' => 0.25],
            $look->with((new Look())->lineColor(Color::Red))->jsonSerialize()
        );
    }

    public function testNumbersOutsideOfTheirRangeBecomeTheNearestInIt(): void
    {
        self::assertSame(['opacity' => 1.0], (new Look())->opacity(7)->jsonSerialize());
        self::assertSame(['opacity' => 0.0], (new Look())->opacity(-1)->jsonSerialize());
        self::assertSame(['flow' => 1.0], (new Look())->flow(INF)->jsonSerialize());
    }

    public function testWhatIsNoNumberIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Look())->opacity(NAN);
    }

    public function testOfTwoLooksTheLaterOneWinsWhereBothSetTheSame(): void
    {
        $look = (new Look())->opacity(0.4)->line(LineStyle::Dashed)->flow(0.2, true);
        $look->with((new Look())->opacity(0.9)->background(Color::Blue)->flow(0.5));

        self::assertSame(
            ['opacity' => 0.9, 'background' => 'blue', 'line' => 'dashed', 'flow' => 0.5],
            $look->jsonSerialize()
        );
    }

    public function testAReadingKnowsItsPartOfTheMaximum(): void
    {
        self::assertSame(0.8, (new Reading(800, 1000))->part());
        self::assertSame(1.0, (new Reading(1200, 1000))->part());
        self::assertSame(0.0, (new Reading(-5, 1000))->part());
        self::assertSame(0.5, (new Reading(50))->part(100));
        self::assertNull((new Reading(50))->part());
        self::assertNull((new Reading(50, 0))->part());
    }
}
