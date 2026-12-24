<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\HostReading;
use Icinga\Module\Topology\Label\HostGroupBoard;
use Icinga\Module\Topology\Label\HostGroupTile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HostGroupBoardTest extends TestCase
{
    /**
     * @return array<string, array{array<string, int>, array<string, int>, bool, ?array{string, bool}}>
     */
    public static function states(): array
    {
        return [
            'all fine'                            => [['up' => 3], ['ok' => 9], true, ['up', false]],
            'a host down'                         => [['up' => 3, 'down' => 1], ['ok' => 9], true, ['down', false]],
            'a handled host'                      => [['up' => 3, 'down-handled' => 1], [], true, ['down', true]],
            'a service problem'                   => [['up' => 3], ['critical' => 1], true, ['critical', false]],
            'a service problem that is not shown' => [['up' => 3], ['critical' => 1], false, ['up', false]],
            'a handled service problem'           => [['up' => 3], ['warning-handled' => 1], true, ['warning', true]],
            'not checked yet'                     => [['pending' => 2], [], true, ['pending', false]],
            'no hosts'                            => [[], [], true, null]
        ];
    }

    public function testWithoutAReadingItOnlyHasTheName(): void
    {
        self::assertSame(['name' => ''], HostGroupBoard::of(new HostGroupTile(), null));
        self::assertSame(['name' => 'gone'], HostGroupBoard::of(new HostGroupTile('gone'), null));
    }

    public function testItCountsTheHostsByStateAndTheProblemsOfTheServices(): void
    {
        $reading = new GroupReading(
            'web',
            'Webservers',
            ['up' => 480, 'down' => 3, 'down-handled' => 17],
            ['ok' => 2000, 'critical' => 4, 'warning-handled' => 2, 'pending' => 9]
        );
        $down = [
            new HostReading('web07', 'Web 7', 'down'),
            new HostReading('web09', 'Web 9', 'down'),
            new HostReading('web11', 'Web 11', 'down'),
            new HostReading('web02', 'Web 2', 'down', true)
        ];

        self::assertSame([
            'name'     => 'Webservers',
            'total'    => 500,
            'hosts'    => [['down', 3], ['down-handled', 17], ['up', 480]],
            'services' => [['critical', 4], ['warning-handled', 2]],
            'list'     => [['Web 7', 'down'], ['Web 9', 'down'], ['Web 11', 'down']],
            'more'     => 17
        ], HostGroupBoard::of(new HostGroupTile('web'), $reading, $down));
    }

    public function testWithoutListAndServicesItHasNeither(): void
    {
        $reading = new GroupReading('web', '', ['up' => 1, 'down' => 1], ['critical' => 4]);
        $down = [new HostReading('web07', 'Web 7', 'down')];
        $board = HostGroupBoard::of(new HostGroupTile('web', 0, false), $reading, $down);

        self::assertSame('web', $board['name']);
        self::assertArrayNotHasKey('services', $board);
        self::assertSame([], $board['list'] ?? null);
        self::assertSame(0, $board['more'] ?? null);
    }

    public function testAGroupWithoutHostsIsEmpty(): void
    {
        $board = HostGroupBoard::of(new HostGroupTile('web'), new GroupReading('web', 'Web', [], []));

        self::assertSame(0, $board['total'] ?? null);
        self::assertSame([], $board['hosts'] ?? null);
        self::assertSame([], $board['services'] ?? null);
    }

    /**
     * @param array<string, int> $hosts
     * @param array<string, int> $services
     * @param ?array{string, bool} $state
     */
    #[DataProvider('states')]
    public function testItsStateIsTheWorstOfWhatItShows(array $hosts, array $services, bool $shown, ?array $state): void
    {
        $tile = new HostGroupTile('web', 3, $shown);

        self::assertSame($state, HostGroupBoard::state($tile, new GroupReading('web', 'Web', $hosts, $services)));
    }
}
