<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Hook;

use Icinga\Module\Topology\Hook\V1\FixedReadings;
use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\HostReading;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GroupReadingTest extends TestCase
{
    /**
     * @return array<string, array{array<string, int>, array<string, int>, ?string}>
     */
    public static function worst(): array
    {
        return [
            'empty'                                   => [[], [], null],
            'all up'                                  => [['up' => 3], ['ok' => 9], 'up'],
            'a service group that is fine'            => [[], ['ok' => 9], 'ok'],
            'a host down'                             => [['up' => 3, 'down' => 1], ['ok' => 9], 'down'],
            'a critical service of hosts that are up' => [['up' => 3], ['ok' => 9, 'critical' => 1], 'critical'],
            'unhandled before handled'                => [['down-handled' => 1], ['warning' => 1], 'warning'],
            'only handled'                            => [['down-handled' => 1], ['critical-handled' => 2],
                'down-handled'],
            'unknown before warning'                  => [['up' => 1], ['warning' => 4, 'unknown' => 1], 'unknown'],
            'not checked yet'                         => [['pending' => 1, 'up' => 2], [], 'pending']
        ];
    }

    /**
     * @param array<string, int> $hosts
     * @param array<string, int> $services
     */
    #[DataProvider('worst')]
    public function testTheWorstStateIsAProblemNobodyHandlesFirst(array $hosts, array $services, ?string $worst): void
    {
        self::assertSame($worst, (new GroupReading('web', 'Web', $hosts, $services))->worst());
    }

    public function testTheTotalCountsHostsAndOfAServiceGroupServices(): void
    {
        self::assertSame(4, (new GroupReading('web', 'Web', ['up' => 3, 'down' => 1], ['ok' => 20]))->total());
        self::assertSame(20, (new GroupReading('http', 'HTTP', [], ['ok' => 19, 'warning' => 1]))->total());
        self::assertSame(0, (new GroupReading('none', 'None', [], []))->total());
    }

    public function testFixedReadingsGiveWhatATestPutIn(): void
    {
        $group = new GroupReading('web', 'Web', ['up' => 1, 'down' => 1], []);
        $readings = new FixedReadings(
            hostGroups: ['web' => $group],
            hosts: ['web' => [new HostReading('web02', 'Web 2', 'down'), new HostReading('web01', 'Web 1', 'up')]]
        );
        $readings->loadHostGroups('web', 'gone');

        self::assertSame($group, $readings->hostGroup('web'));
        self::assertNull($readings->hostGroup('gone'));
        self::assertNull($readings->serviceGroup('web'));
        self::assertSame(['web', 'gone'], $readings->loaded());
        self::assertCount(2, $readings->hosts('web'));
        self::assertSame(['web02'], array_column($readings->hosts('web', problems: true), 'name'));
        self::assertCount(1, $readings->hosts('web', limit: 1));
        self::assertSame([], $readings->hosts('gone'));
    }
}
