<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use DateTime;
use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\Service;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Icingadb\Model\State;
use Icinga\Module\Topology\Label\Tip;
use PHPUnit\Framework\TestCase;

final class TipTest extends TestCase
{
    public function testAHostHasItsNameStateTimeAndTheFirstLineOfItsOutput(): void
    {
        $host = $this->host('web01', 1, "\nPING CRITICAL <b>\nmore", new DateTime('-1 day -2 hours'));

        self::assertSame(
            ['name' => 'web01', 'state' => 'down', 'since' => 'for 1d 2h', 'output' => 'PING CRITICAL <b>'],
            Tip::ofHost($host, 'Webserver', [])
        );
    }

    public function testSendsOnlyWhatItHas(): void
    {
        self::assertSame(['state' => 'up'], Tip::ofHost($this->host('web01'), 'web01', []));
    }

    public function testALongOutputIsCut(): void
    {
        $output = Tip::ofHost($this->host('web01', 0, str_repeat('ä', 500)), 'web01', [])['output'] ?? '';

        self::assertSame(Tip::MAX_OUTPUT, mb_strlen($output));
        self::assertStringEndsWith('ä…', $output);
    }

    public function testNamesTheFirstProblemsOfTheHostAndCountsTheOthers(): void
    {
        $services = array_map(fn(int $i): Service => $this->service("s$i", 2, $i === 2), range(1, 7));
        // One that is not checked yet is no problem
        $tip = Tip::ofHost($this->host('web01'), 'web01', [...$services, $this->service('new', 99)]);

        self::assertSame([
            ['name' => 's1', 'state' => 'critical'],
            ['name' => 's2', 'state' => 'critical', 'handled' => true]
        ], array_slice($tip['services'] ?? [], 0, 2));
        self::assertCount(Tip::MAX_SERVICES, $tip['services'] ?? []);
        self::assertSame(2, $tip['more'] ?? null);
    }

    public function testAServiceIsNamedWithItsHost(): void
    {
        self::assertSame(
            ['name' => 'db02: replication', 'state' => 'critical', 'handled' => true],
            Tip::ofService($this->service('replication', 2, true), $this->host('db02'))
        );
    }

    private function host(string $name, int $code = 0, ?string $output = null, ?DateTime $since = null): Host
    {
        $host = new Host();
        $host->name = $name;
        $host->state = new HostState();
        $this->fill($host->state, $code, $output, $since);

        return $host;
    }

    private function service(string $name, int $code, bool $handled = false): Service
    {
        $service = new Service();
        $service->display_name = $name;
        $service->state = new ServiceState();
        $this->fill($service->state, $code, handled: $handled);

        return $service;
    }

    private function fill(
        State $state,
        int $code,
        ?string $output = null,
        ?DateTime $since = null,
        bool $handled = false
    ): void {
        $state->setProperties([
            'soft_state'        => $code,
            'is_problem'        => $code > 0 && $code < 99,
            'is_handled'        => $handled,
            'output'            => $output,
            'last_state_change' => $since
        ]);
    }
}
