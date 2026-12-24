<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\ProvidedHook;

use Icinga\Module\Topology\Hook\V1\FixedReadings;
use Icinga\Module\Topology\Hook\V1\GroupReading;
use Icinga\Module\Topology\Hook\V1\HostReading;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\PlainSection;
use Icinga\Module\Topology\ProvidedHook\HostGroupElement;
use ipl\Web\Url;
use PHPUnit\Framework\TestCase;

final class HostGroupElementTest extends TestCase
{
    private const TYPE = 'topology-hostgroup';

    public function testItAddsOneTypeThatIsSizedAndFramed(): void
    {
        $types = $this->hook()->types();

        self::assertSame(['hostgroup'], array_column($types, 'name'));
        self::assertTrue($types[0]->resizable);
        self::assertTrue($types[0]->framed);
        self::assertSame(['hostgroup.js'], $this->hook()->scripts());
    }

    public function testEachTileGetsItsGroupWithOneQueryForAll(): void
    {
        $readings = new FixedReadings(
            hostGroups: [
                'web' => new GroupReading('web', 'Webservers', ['up' => 2, 'down' => 1], ['ok' => 5, 'warning' => 1]),
                'db'  => new GroupReading('db', 'Databases', ['up' => 3], ['ok' => 9])
            ],
            hosts: ['web' => [new HostReading('web02', 'Web 2', 'down'), new HostReading('web01', 'Web 1', 'up')]]
        );
        $web = $this->tile(1, ['group' => 'web']);
        $db = $this->tile(2, ['group' => 'db']);
        $again = $this->tile(3, ['group' => 'web', 'list' => 0, 'services' => false]);
        $gone = $this->tile(4, ['group' => 'gone']);
        $new = $this->tile(5, []);
        $host = new Item(Kind::Element, 6, 'web01', ['group' => 'web'], 'up', host: 'web01');

        $this->hook()->decorate([$web, $db, $again, $gone, $new, $host], $readings);

        self::assertSame(['web', 'db', 'gone'], $readings->loaded());
        $content = $web->added()['content'] ?? [];
        self::assertSame('Webservers', $content['name'] ?? null);
        self::assertSame('3 hosts', $content['count'] ?? null);
        self::assertSame([['down', 1], ['up', 2]], $content['hosts'] ?? null);
        self::assertSame([['warning', 1]], $content['services'] ?? null);
        self::assertSame([['Web 2', 'down']], $content['list'] ?? null);
        self::assertSame(['state' => 'down', 'handled' => false], $web->added()['shown']);
        self::assertSame('/hosts?hostgroup.name=web', $web->added()['opens']);
        self::assertCount(2, $web->added()['actions']);

        self::assertSame(['state' => 'up', 'handled' => false], $db->added()['shown']);
        self::assertSame([], $db->added()['content']['list'] ?? null);
        self::assertSame([], $again->added()['content']['list'] ?? null);
        self::assertArrayNotHasKey('services', $again->added()['content'] ?? []);

        // A group that is gone or that the user may not see: no state, no link, a hint
        self::assertSame('gone', $gone->added()['content']['name'] ?? null);
        self::assertArrayHasKey('hint', $gone->added()['content'] ?? []);
        self::assertNull($gone->added()['shown']);
        self::assertNull($gone->added()['opens']);
        self::assertSame([], $gone->added()['actions']);
        self::assertArrayHasKey('hint', $new->added()['content'] ?? []);
        self::assertNull($host->added()['content']);
        self::assertNull($host->added()['opens']);
    }

    public function testAGroupOfOneHostHasOneHost(): void
    {
        $readings = new FixedReadings(hostGroups: ['one' => new GroupReading('one', 'One', ['up' => 1], [])]);
        $tile = $this->tile(1, ['group' => 'one']);
        $this->hook()->decorate([$tile], $readings);

        self::assertSame('1 host', $tile->added()['content']['count'] ?? null);
    }

    public function testOnlyATileHasTheFieldsAndTheyAreStored(): void
    {
        $hook = $this->hook();
        $section = new PlainSection();
        $hook->fields($section, new Item(Kind::Element, 1, 'web01', host: 'web01'));
        $hook->fields($section, new Item(Kind::Plan, 1, 'Core'));
        self::assertSame([], $section->names());

        $item = $this->tile(1, ['group' => 'web', 'list' => 5]);
        $hook->fields($section, $item);
        self::assertSame(['group', 'list', 'services'], $section->names());
        self::assertSame(['web', '5', 'y'], array_map($section->value(...), $section->names()));
        self::assertCount(1, $section->hints());

        $sent = new PlainSection(['group' => 'db', 'list' => '0', 'services' => 'n']);
        $hook->fields($sent, $item);
        self::assertSame([], $sent->errors());
        self::assertSame(['group' => 'db', 'list' => 0, 'services' => false], $hook->settings($sent->values(), $item));
        self::assertSame([], $hook->settings($sent->values(), new Item(Kind::Element, 2, 'web01')));

        $wrong = new PlainSection(['list' => '7']);
        $hook->fields($wrong, $item);
        self::assertCount(1, $wrong->errors());
    }

    private function hook(): HostGroupElement
    {
        return new HostGroupElement(function (string $path, array $params): Url {
            $url = self::createStub(Url::class);
            $url->method('getAbsoluteUrl')->willReturn(
                '/' . basename($path) . '?' . urldecode(http_build_query($params))
            );

            return $url;
        });
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function tile(int $id, array $settings): Item
    {
        return new Item(Kind::Element, $id, '', $settings, type: self::TYPE);
    }
}
