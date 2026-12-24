<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Widget;

use Icinga\Module\Icingadb\Model\Host;
use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Topology\Widget\HostList;
use PHPUnit\Framework\TestCase;

final class HostListTest extends TestCase
{
    public function testAHostIsFoundByItsNamesAndThoseOfItsHostGroups(): void
    {
        $html = (new HostList([$this->host('db01', 'Database db01')], [], [
            'db01' => ['databases' => 'Databases', 'berlin' => 'Site Berlin']
        ]))->render();

        self::assertStringContainsString(
            'data-search="database db01 db01 databases berlin databases site berlin"',
            $html
        );
        self::assertStringContainsString('data-groups="[&quot;databases&quot;,&quot;berlin&quot;]"', $html);
    }

    public function testTheHostGroupsOfAllHostsAreTheChoiceSortedByTheirDisplayNames(): void
    {
        $html = (new HostList([$this->host('a'), $this->host('b'), $this->host('c')], [], [
            'a' => ['web' => 'Webserver', 'all' => 'alle'],
            'b' => ['web' => 'Webserver', '<b>' => 'Odd & "quoted"']
        ]))->render();

        self::assertSame(1, substr_count($html, '<select'));
        self::assertMatchesRegularExpression(
            '~<option value="">All host groups</option>'
            . '<option value="all">alle</option>'
            . '<option value="<b>">Odd &amp; &quot;quoted&quot;</option>'
            . '<option value="web">Webserver</option></select>~',
            $html
        );
        // A host in no group is found without one
        self::assertStringContainsString('data-host="c" data-search="c c" data-groups="[]"', $html);
    }

    public function testWithoutHostGroupsThereIsNoChoice(): void
    {
        $html = (new HostList([$this->host('a')], []))->render();

        self::assertStringNotContainsString('<select', $html);
        self::assertStringContainsString('type="search"', $html);
    }

    private function host(string $name, ?string $label = null): Host
    {
        $state = new HostState();
        $state->soft_state = 0;

        $host = new Host();
        $host->name = $name;
        $host->display_name = $label ?? $name;
        $host->state = $state;

        return $host;
    }
}
