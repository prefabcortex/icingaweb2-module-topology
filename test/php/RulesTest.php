<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Topology\Plan\Rules;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    public function testTwoAreConnectedInEitherDirection(): void
    {
        $connections = [[['element', 1], ['group', 2]]];

        self::assertTrue(Rules::connected($connections, [['element', 1], ['group', 2]]));
        self::assertTrue(Rules::connected($connections, [['group', 2], ['element', 1]]));
    }

    public function testAnElementAndAGroupWithTheSameIdAreNotTheSame(): void
    {
        self::assertFalse(Rules::connected([[['element', 1], ['element', 2]]], [['element', 1], ['group', 2]]));
    }

    public function testAGroupCanMoveOutOfAllGroups(): void
    {
        self::assertTrue(Rules::movable([1 => null, 2 => 1], null, [['group', 1]]));
    }

    public function testAGroupCannotMoveIntoItselfOrIntoWhatIsInIt(): void
    {
        $parents = [1 => null, 2 => 1, 3 => 2];

        self::assertFalse(Rules::movable($parents, 1, [['group', 1]]));
        self::assertFalse(Rules::movable($parents, 3, [['group', 1]]));
        self::assertTrue(Rules::movable($parents, 1, [['group', 3]]));
    }

    public function testAGroupOfAnotherPlanIsNoPlaceToMoveTo(): void
    {
        self::assertFalse(Rules::movable([1 => null], 9, [['element', 1]]));
    }

    public function testInAGroupCountsAlsoIfThereAreGroupsBetween(): void
    {
        $parents = [1 => null, 2 => 1, 3 => null];

        self::assertTrue(Rules::inside($parents, 2, [['group', 2]]));
        self::assertTrue(Rules::inside($parents, 2, [['element', 5], ['group', 1]]));
        self::assertFalse(Rules::inside($parents, 2, [['element', 1], ['group', 3]]));
        self::assertFalse(Rules::inside($parents, null, [['group', 1]]));
    }
}
