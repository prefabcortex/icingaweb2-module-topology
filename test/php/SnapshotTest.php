<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Topology\Plan\Snapshot;
use ipl\Sql\Connection;
use PHPUnit\Framework\TestCase;

final class SnapshotTest extends TestCase
{
    public function testAChangeOutsideOfAnEditSessionSavesNothing(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('insert');

        Snapshot::before($db, 1, null);
    }

    public function testMapsTheIdsInTheKeysOfThePositions(): void
    {
        $positions = '{"element:1":{"x":1,"y":2},"group:1":{"x":3,"y":4},"connection:7":{"x":5,"y":6}}';
        $ids = ['element' => [1 => 20], 'group' => [1 => 30], 'connection' => [7 => 40]];

        self::assertSame(
            '{"element:20":{"x":1,"y":2},"group:30":{"x":3,"y":4},"connection:40":{"x":5,"y":6}}',
            Snapshot::mapKeys($positions, $ids)
        );
    }

    public function testMapsTheGroupsOfAViewAndSortsThem(): void
    {
        self::assertSame('down', Snapshot::mapView('down', []));
        self::assertSame(
            'right:group:12:group:20',
            Snapshot::mapView('right:group:3:group:9', ['group' => [3 => 20, 9 => 12]])
        );
    }
}
