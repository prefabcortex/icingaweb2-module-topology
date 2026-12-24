<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Plan\Problems;
use PHPUnit\Framework\TestCase;

final class ProblemsTest extends TestCase
{
    public function testCriticalAndDownAreRedAllOtherProblemsYellow(): void
    {
        $counts = [];
        foreach (['critical', 'down', 'warning', 'unknown', 'unreachable'] as $state) {
            $counts = Problems::add($counts, 7, $state);
        }

        self::assertSame([7 => ['critical' => 2, 'warning' => 3]], $counts);
    }

    public function testAHostThatIsDownButNotReachableIsUnreachable(): void
    {
        $host = fn(int $state, bool $reachable): HostState => (new HostState())->setProperties([
            'soft_state'   => $state,
            'is_reachable' => $reachable
        ]);

        self::assertSame('down', GraphItem::nameOf($host(1, true)));
        self::assertSame('unreachable', GraphItem::nameOf($host(1, false)));
        self::assertSame('up', GraphItem::nameOf($host(0, false)));
        self::assertSame('unknown', GraphItem::nameOf((new ServiceState())->setProperties(['soft_state' => 3])));
    }
}
