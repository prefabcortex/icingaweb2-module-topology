<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Topology\Plan\Snapshot;
use ipl\Sql\Connection;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class SnapshotTest extends TestCase
{
    public function testUndoLeavesAStepOfAnotherSessionAlone(): void
    {
        $rows = self::createStub(PDOStatement::class);
        $rows->method('fetchAll')->willReturn([['id' => 7, 'session' => 'theirs', 'content' => '{}']]);
        $db = $this->createMock(Connection::class);
        $db->method('transaction')->willReturnCallback(fn(callable $callback): mixed => $callback($db));
        $db->method('prepexec')->willReturn($rows);
        $db->expects(self::never())->method('insert');
        $db->expects(self::never())->method('update');
        $db->expects(self::never())->method('delete');

        self::assertFalse(Snapshot::undo($db, 1, 'mine'));
    }

    public function testAChangeOutsideOfAnEditSessionIsNoStep(): void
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

    public function testMapsTheIdsOfSizesAndCornersToo(): void
    {
        self::assertSame(
            '{"element:20:size":{"x":200,"y":90},"group:30:corner":{"x":3,"y":4}}',
            Snapshot::mapKeys(
                '{"element:1:size":{"x":200,"y":90},"group:1:corner":{"x":3,"y":4}}',
                ['element' => [1 => 20], 'group' => [1 => 30]]
            )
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
