<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Extension;

use ArrayObject;
use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Graph\GroupNode;
use Icinga\Module\Topology\Hook\V1\Action;
use Icinga\Module\Topology\Hook\V1\Button;
use Icinga\Module\Topology\Hook\V1\Color;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\FixedReadings;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\Look;
use Icinga\Module\Topology\Hook\V1\Reading;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Plan\Connection;
use Icinga\Module\Topology\Plan\Element;
use Icinga\Module\Topology\Plan\Group;
use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\ProvidedHook\PlanElement;
use ipl\Web\Url;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ExtensionsTest extends TestCase
{
    public function testAnExtensionSeesAllItemsWithItsOwnSettingsAndTheirStates(): void
    {
        $seen = new class extends ExtensionHook {
            /** @var list<Item> */
            private array $seen = [];

            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                $this->seen = $items;
            }

            /**
             * @return list<Item>
             */
            public function seen(): array
            {
                return $this->seen;
            }
        };
        $settings = ['mine' => ['element:1' => ['a' => 1]], 'other' => ['element:3' => ['b' => 2]]];

        $settings['mine']['plan:9'] = ['c' => 3];
        $added = Extensions::decorate(['mine' => [$seen]], $this->plan(), $this->items(), $settings, $this->readings());

        self::assertSame(['failed' => [], 'actions' => [], 'contents' => []], $added);
        self::assertSame(
            ['plan:9', 'group:2', 'element:1', 'element:3', 'connection:5'],
            array_map(fn(Item $item): string => $item->key(), $seen->seen())
        );
        [$plan, $group, $web, $db, $line] = $seen->seen();
        self::assertSame([Kind::Plan, 'Core', ['c' => 3]], [$plan->kind, $plan->label, $plan->settings]);
        self::assertSame([Kind::Group, 'DMZ', null], [$group->kind, $group->label, $group->state]);
        self::assertSame([null, 'mine-note'], [$web->type, $db->type]);
        self::assertSame(['a' => 1], $web->settings);
        self::assertSame(['down', true, 'web01'], [$web->state, $web->handled, $web->host]);
        self::assertSame([], $db->settings);
        self::assertSame(['ok', false, 'db01!mysql'], [$line->state, $line->handled, $line->service]);
    }

    public function testTheLooksOfAllExtensionsAreDrawnTheLaterOneWins(): void
    {
        $fades = new class extends ExtensionHook {
            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($items as $item) {
                    if ($item->kind !== Kind::Element) {
                        continue;
                    }

                    $item->look()->opacity(0.4)->background(Color::Red);
                }
            }
        };
        $flows = new class extends ExtensionHook {
            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                $part = $readings->get('fw!wan!down')?->part() ?? 0.0;
                foreach ($items as $item) {
                    match ($item->kind) {
                        Kind::Connection => $item->look()->flow($part),
                        Kind::Element => $item->look()->opacity(0.9),
                        Kind::Group, Kind::Plan => null
                    };
                }
            }
        };

        $items = $this->items();
        Extensions::decorate(['a' => [$fades], 'b' => [$flows]], $this->plan(), $items, [], $this->readings());

        self::assertSame(['opacity' => 0.9, 'background' => 'red'], $this->look($items['element:1']));
        self::assertSame(['flow' => 0.8], $this->look($items['connection:5']));
        self::assertNull($this->look($items['group:2']));
    }

    public function testAnExtensionThatFailsIsToldAndLeavesNoLooksTheOthersStay(): void
    {
        $fails = new class extends ExtensionHook {
            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                $items[1]->look()->opacity(0.1);
                $items[2]->badge('gone')->row('a', 'b');

                throw new RuntimeException('Broken');
            }
        };
        $works = new class extends ExtensionHook {
            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                $items[2]->look()->opacity(0.5);
            }
        };

        $items = $this->items();
        $added = Extensions::decorate(
            ['bad' => [$fails], 'good' => [$works]],
            $this->plan(),
            $items,
            [],
            $this->readings()
        );

        self::assertSame(['bad'], $added['failed']);
        self::assertNull($this->look($items['group:2']));
        self::assertSame(['opacity' => 0.5], $this->look($items['element:1']));
        self::assertArrayNotHasKey('badges', $items['element:1']->jsonSerialize()['data']);
    }

    public function testRowsBadgesTipsAndActionsOfAllExtensionsAreAddedTheActionsOfThePlanApart(): void
    {
        $extension = fn(string $name): ExtensionHook => new class ($name) extends ExtensionHook {
            public function __construct(private readonly string $name)
            {
            }

            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($items as $item) {
                    match ($item->kind) {
                        Kind::Plan => $item->action("Report of $this->name", 'https://example.com/report', 'file'),
                        Kind::Element => $item->row($this->name, '1')->badge($this->name, Color::Blue)
                            ->tip('Uptime', $this->name)
                            ->action('Wiki', 'https://example.com/wiki'),
                        Kind::Connection => $item->row('speed', '1 Gbit'),
                        Kind::Group => null
                    };
                }
            }
        };

        $items = $this->items();
        $added = Extensions::decorate(
            ['a' => [$extension('a')], 'b' => [$extension('b')]],
            $this->plan(),
            $items,
            [],
            $this->readings()
        );

        self::assertSame(
            ['Report of a', 'Report of b'],
            array_map(fn(Action $action): string => $action->jsonSerialize()['label'], $added['actions'])
        );
        $web = $items['element:1']->jsonSerialize()['data'];
        self::assertSame([['name' => 'a', 'value' => '1'], ['name' => 'b', 'value' => '1']], $web['rows']);
        self::assertSame(
            [['text' => 'a', 'color' => 'blue'], ['text' => 'b', 'color' => 'blue']],
            $web['badges']
        );
        self::assertSame([['name' => 'Uptime', 'value' => 'a'], ['name' => 'Uptime', 'value' => 'b']], $web['tips']);
        self::assertJsonStringEqualsJsonString(
            (string) json_encode(array_fill(0, 2, ['label' => 'Wiki', 'url' => 'https://example.com/wiki'])),
            (string) json_encode($web['actions'])
        );
        // A connection without a label gets one for its rows
        $line = $items['connection:5']->jsonSerialize()['data'];
        self::assertSame(array_fill(0, 2, ['name' => 'speed', 'value' => '1 Gbit']), $line['rows']);
        self::assertSame(['title' => ''], $line['label']);
        self::assertArrayNotHasKey('rows', $items['group:2']->jsonSerialize()['data']);
        self::assertArrayNotHasKey('tips', $items['group:2']->jsonSerialize()['data']);
    }

    public function testOnlyTheExtensionOfATypeSaysWhatItsElementsShow(): void
    {
        $extension = fn(string $text): ExtensionHook => new class ($text) extends ExtensionHook {
            public function __construct(private readonly string $text)
            {
            }

            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($items as $item) {
                    $item->content($this->text === '' ? [] : ['text' => $this->text]);
                }
            }
        };

        $items = $this->items();
        $added = Extensions::decorate(
            ['mine' => [$extension('mine')], 'other' => [$extension('other')]],
            $this->plan(),
            $items,
            [],
            $this->readings()
        );

        // That of the plan is for the scripts of each extension
        self::assertSame(
            '{"mine":{"text":"mine"},"other":{"text":"other"}}',
            json_encode($added['contents'])
        );
        self::assertSame('{"text":"mine"}', json_encode($items['element:3']->jsonSerialize()['data']['content']));
        self::assertArrayNotHasKey('content', $items['element:1']->jsonSerialize()['data']);
        self::assertArrayNotHasKey('content', $items['group:2']->jsonSerialize()['data']);

        // Nothing to show is still an object for the script
        $items = $this->items();
        $added = Extensions::decorate(['mine' => [$extension('')]], $this->plan(), $items, [], $this->readings());
        self::assertSame('{"mine":{}}', json_encode($added['contents']));
        self::assertSame('{}', json_encode($items['element:3']->jsonSerialize()['data']['content']));
    }

    public function testOnlyTheExtensionOfATypeGivesItsElementsAState(): void
    {
        $extension = fn(string $state, bool $handled): ExtensionHook => new class (
            $state,
            $handled
        ) extends ExtensionHook {
            public function __construct(private readonly string $state, private readonly bool $handled)
            {
            }

            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($items as $item) {
                    $item->shows($this->state, $this->handled);
                }
            }
        };

        $items = $this->items();
        Extensions::decorate(
            ['mine' => [$extension('critical', false)], 'other' => [$extension('ok', false)]],
            $this->plan(),
            $items,
            [],
            $this->readings()
        );
        $own = $items['element:3']->jsonSerialize()['data'];
        self::assertSame('critical', $own['state']);
        self::assertArrayNotHasKey('handled', $own);
        self::assertSame(['critical'], $own['problems']);
        // An element of the module keeps the state of its host
        $other = $items['element:1']->jsonSerialize()['data'];
        self::assertSame('down', $other['state']);
        self::assertArrayNotHasKey('problems', $other);

        // A handled problem is less bad than one nobody handles, and what is fine is no problem
        $severity = function (string $state, bool $handled) use ($extension): mixed {
            $items = $this->items();
            $mine = ['mine' => [$extension($state, $handled)]];
            Extensions::decorate($mine, $this->plan(), $items, [], $this->readings());

            return $items['element:3']->jsonSerialize()['data']['severity'];
        };
        self::assertGreaterThan($severity('critical', true), $severity('warning', false));
        self::assertGreaterThan($severity('warning', true), $severity('critical', true));
        self::assertSame(0, $severity('ok', false));
        self::assertLessThanOrEqual(16, $severity('pending', false));
        self::assertGreaterThan(16, $severity('warning', true));
    }

    public function testOnlyTheExtensionOfATypeSaysWhatAClickOnItsElementsOpens(): void
    {
        $url = self::createStub(Url::class);
        $url->method('getAbsoluteUrl')->willReturn('/icingaweb2/icingadb/hosts?hostgroup.name=web');
        $extension = new class ($url) extends ExtensionHook {
            public function __construct(private readonly Url $url)
            {
            }

            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($items as $item) {
                    $item->opens($this->url);
                }
            }
        };

        $items = $this->items();
        $before = $items['element:1']->jsonSerialize()['data']['url'] ?? null;
        Extensions::decorate(['mine' => [$extension]], $this->plan(), $items, [], $this->readings());

        self::assertSame(
            '/icingaweb2/icingadb/hosts?hostgroup.name=web',
            $items['element:3']->jsonSerialize()['data']['url']
        );
        self::assertSame($before, $items['element:1']->jsonSerialize()['data']['url'] ?? null);
        self::assertArrayNotHasKey('url', $items['group:2']->jsonSerialize()['data']);
    }

    public function testAClickDoesOnlyWhatTheExtensionOfTheTypeOffersNow(): void
    {
        /** @var ArrayObject<int, string> $done */
        $done = new ArrayObject();
        $act = fn(string $module, int $element, string $name, bool $offers = true): bool => Extensions::act(
            [$module => [$this->button($done, $offers)]],
            $this->plan(),
            $this->items(),
            ['mine' => ['element:3' => ['target' => 'db01']]],
            $this->readings(),
            $this->plan()->elements[$element],
            $name
        );

        self::assertTrue($act('mine', 3, 'check'));
        self::assertFalse($act('mine', 3, 'delete'));
        self::assertFalse($act('mine', 1, 'check'), 'An element of the module itself');
        self::assertFalse($act('other', 3, 'check'), 'An element of another extension');
        self::assertFalse($act('mine', 3, 'check', false), 'Offered when the plan was loaded, not now');
        self::assertSame(['check {"target":"db01"}'], $done->getArrayCopy());
    }

    public function testOnlyTheElementsOfAnExtensionAreItsButtons(): void
    {
        $items = $this->items();
        $extensions = ['mine' => [$this->button(new ArrayObject())]];
        Extensions::decorate($extensions, $this->plan(), $items, [], $this->readings());

        self::assertTrue($items['element:3']->isButton());
        self::assertSame(
            [['name' => 'check', 'confirm' => null]],
            $items['element:3']->jsonSerialize()['data']['acts']
        );
        self::assertFalse($items['element:1']->isButton());
        self::assertFalse($items['group:2']->isButton());
    }

    public function testAnExtensionThatFailsToOfferDoesNothingAndOneThatFailsToActIsHeard(): void
    {
        $act = fn(ExtensionHook $extension): bool => Extensions::act(
            ['mine' => [$extension]],
            $this->plan(),
            $this->items(),
            [],
            $this->readings(),
            $this->plan()->elements[3],
            'check'
        );
        $fails = new class extends ExtensionHook {
            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                $items[3]->acts('check');

                throw new RuntimeException('Broken');
            }
        };

        self::assertFalse($act($fails));

        $this->expectException(RuntimeException::class);
        $act($this->button(new ArrayObject(), fails: true));
    }

    public function testTheTypesAndShapesOfTheExtensionsAreNamedAfterTheirModule(): void
    {
        $notes = new class extends ExtensionHook {
            /**
             * @return list<ElementType>
             */
            public function types(): array
            {
                return [new ElementType('note', 'Note', 'note-sticky', [], true, false, false)];
            }

            /**
             * @return array<string, string>
             */
            public function shapes(): array
            {
                return ['router' => 'Router', 'Bad Name' => 'Refused', 'switch' => 'Switch'];
            }
        };
        $fails = new class extends ExtensionHook {
            /**
             * @return list<ElementType>
             */
            public function types(): array
            {
                throw new RuntimeException('Broken');
            }

            /**
             * @return array<string, string>
             */
            public function shapes(): array
            {
                throw new RuntimeException('Broken');
            }
        };
        $extensions = ['mine' => [$notes, new PlanElement()], 'bad' => [$fails]];

        $types = Extensions::types($extensions);
        // A module can provide several hooks
        self::assertSame(['mine-note', 'mine-plan'], array_keys($types));
        self::assertSame('Note', $types['mine-note']->label);
        self::assertSame(
            ['mine-router' => 'Router', 'mine-switch' => 'Switch'],
            Extensions::shapes($extensions)
        );
    }

    public function testTheButtonsOfTheExtensionsAreNamedAfterTheirModule(): void
    {
        $tv = new class extends ExtensionHook {
            /**
             * @return list<Button>
             */
            public function buttons(): array
            {
                return [new Button('tv', 'Follow the problems', 'tv'), new Button('legend', 'Legend')];
            }
        };
        $fails = new class extends ExtensionHook {
            /**
             * @return list<Button>
             */
            public function buttons(): array
            {
                throw new RuntimeException('Broken');
            }
        };

        $buttons = Extensions::buttons(['bad' => [$fails], 'mine' => [$tv]]);
        self::assertSame(['mine-tv', 'mine-legend'], array_keys($buttons));
        self::assertSame(
            ['Follow the problems', 'tv', 'circle'],
            [$buttons['mine-tv']->title, $buttons['mine-tv']->icon, $buttons['mine-legend']->icon]
        );
    }

    public function testTheScriptsAreNamedAsRequireKnowsThem(): void
    {
        self::assertSame(
            ['topologygauges/gauges', 'topologyshapes/shapes/router'],
            Extensions::scriptNames([
                ['/m/gauges/public/js/gauges.js', '/m/gauges/public/js', 'topologygauges'],
                ['/m/shapes/public/js/shapes/router.js', '/m/shapes/public/js', 'topologyshapes']
            ])
        );
    }

    public function testByDefaultAnExtensionStoresWhatItsFieldsHoldWithoutTheEmptyOnes(): void
    {
        $extension = new class extends ExtensionHook {
        };

        self::assertSame(
            ['opacity' => '40', 'dashed' => 'n'],
            $extension->settings(
                ['opacity' => '40', 'color' => '', 'value' => null, 'dashed' => 'n'],
                new Item(Kind::Element, 1, 'web01')
            )
        );
        self::assertSame('', $extension->label());
        self::assertSame(['a' => 1], $extension->copied(['a' => 1], ['element' => [1 => 2]]));
        self::assertSame(
            [[], [], [], []],
            [$extension->types(), $extension->shapes(), $extension->buttons(), $extension->scripts()]
        );
    }

    /**
     * An extension that offers the action "check" on all items
     *
     * @param ArrayObject<int, string> $done Gets what it did, with the settings it got
     */
    private function button(ArrayObject $done, bool $offers = true, bool $fails = false): ExtensionHook
    {
        return new class ($done, $offers, $fails) extends ExtensionHook {
            /**
             * @param ArrayObject<int, string> $done
             */
            public function __construct(
                private readonly ArrayObject $done,
                private readonly bool $offers,
                private readonly bool $fails
            ) {
            }

            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($this->offers ? $items : [] as $item) {
                    $item->acts('check');
                }
            }

            public function act(Item $item, string $name): void
            {
                if ($this->fails) {
                    throw new RuntimeException('Broken');
                }

                $this->done->append($name . ' ' . json_encode($item->settings));
            }
        };
    }

    /**
     * @return ?array<string, mixed>
     */
    private function look(GraphItem $item): ?array
    {
        $look = $item->jsonSerialize()['data']['look'] ?? null;

        return $look instanceof Look ? $look->jsonSerialize() : null;
    }

    private function plan(): Plan
    {
        $group = new Group(2, 'DMZ', null, null);
        $web = new Element(1, 'web01', null, 'box', 'web01', false, 2, [], [], null);
        $db = new Element(3, 'db01', null, 'box', null, false, null, [], [], null, 'mine-note');

        return new Plan(
            [2 => $group],
            [1 => $web, 3 => $db],
            [new Connection(5, $web, $db, 'sql', 'db01!mysql', [], null)],
            [],
            9,
            'Core'
        );
    }

    /**
     * @return array<string, GraphItem>
     */
    private function items(): array
    {
        $drawn = fn(string $key, array $data): GraphItem => new class ($key, $data) extends GraphItem {
        };

        return [
            'group:2'      => new GroupNode(new Group(2, 'DMZ', null, null)),
            'element:1'    => $drawn('element:1', ['state' => 'down', 'handled' => true]),
            'element:3'    => $drawn('element:3', []),
            'connection:5' => $drawn('connection:5', ['state' => 'ok'])
        ];
    }

    private function readings(): Readings
    {
        return new FixedReadings(['fw!wan!down' => new Reading(800, 1000)]);
    }
}
