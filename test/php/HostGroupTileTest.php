<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use Icinga\Module\Topology\Label\HostGroupTile;
use PHPUnit\Framework\TestCase;

final class HostGroupTileTest extends TestCase
{
    public function testOnlyWhatIsNotTheDefaultIsStored(): void
    {
        self::assertSame([], HostGroupTile::from([])->toArray());
        self::assertSame([], HostGroupTile::from(['group' => '  ', 'list' => '3', 'services' => 'y'])->toArray());
        self::assertSame(
            ['group' => 'webservers', 'list' => 10, 'services' => false],
            HostGroupTile::from(['group' => ' webservers ', 'list' => '10', 'services' => 'n', 'other' => 1])->toArray()
        );
        self::assertSame(['list' => 0], HostGroupTile::from(['list' => 0])->toArray());
    }

    public function testWhatDoesNotFitIsLeftOut(): void
    {
        $tile = HostGroupTile::from(['group' => ['x'], 'list' => 7, 'services' => 'maybe']);

        self::assertNull($tile->group);
        self::assertSame(3, $tile->list);
        self::assertTrue($tile->services);
        self::assertSame(3, HostGroupTile::from(['list' => 'many'])->list);
    }

    public function testWhatIsStoredComesBackTheSame(): void
    {
        $stored = ['group' => 'web', 'list' => 5, 'services' => false];

        self::assertSame($stored, HostGroupTile::from($stored)->toArray());
    }
}
