<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Icingadb\Model\HostState;
use Icinga\Module\Icingadb\Model\ServiceState;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Graph\GraphItem;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\FixedReadings;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Plan\Element;
use Icinga\Module\Topology\Plan\Problems;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProblemsTest extends TestCase
{
    public function testEachElementWithAProblemNobodyHandlesCountsOnceForItsPlan(): void
    {
        $counts = $this->counted(
            [1 => ['critical' => 1, 'warning' => 1]],
            [
                1 => [$this->lamp('critical'), $this->lamp('down'), $this->lamp('warning')],
                2 => [$this->lamp('unknown'), $this->lamp('unreachable'), $this->lamp('critical', true)],
                3 => [$this->lamp('ok'), $this->lamp('up'), $this->lamp('pending'), $this->lamp('warning', true)]
            ],
            ['mine' => [$this->lamps()]]
        );

        self::assertSame(
            [1 => ['critical' => 3, 'warning' => 2], 2 => ['critical' => 0, 'warning' => 2]],
            $counts
        );
    }

    public function testAnExtensionThatFailsDoesNotCountTheOthersDo(): void
    {
        $fails = new class extends ExtensionHook {
            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($items as $item) {
                    $item->shows('critical');
                }

                throw new RuntimeException('Broken');
            }
        };
        $counts = $this->counted(
            [1 => ['critical' => 0, 'warning' => 1]],
            [1 => [['bad-lamp', []], $this->lamp('critical')], 2 => [['bad-lamp', []]]],
            ['bad' => [$fails], 'mine' => [$this->lamps()]]
        );

        self::assertSame([1 => ['critical' => 1, 'warning' => 1]], $counts);
    }

    public function testAnExtensionWithoutElementsIsNotAsked(): void
    {
        $extension = $this->createMock(ExtensionHook::class);
        $extension->expects(self::never())->method('decorate');

        self::assertSame([], $this->counted([], [1 => [$this->lamp('ok')]], ['other' => [$extension]]));
    }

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

    public function testAPlanAddsTheNumbersOfAllPlansBelowIt(): void
    {
        // The plan 1 shows 2, that shows 3
        $sums = $this->added([1 => [1, 0], 2 => [0, 2], 3 => [4, 1]], [1 => [2], 2 => [3]]);

        self::assertSame([1 => [5, 3], 2 => [4, 3], 3 => [4, 1]], $sums);
    }

    public function testAPlanWithoutProblemsOfItsOwnHasThoseBelowIt(): void
    {
        self::assertSame([3 => [4, 1], 1 => [4, 1], 2 => [4, 1]], $this->added([3 => [4, 1]], [1 => [2], 2 => [3]]));
        self::assertSame([], $this->added([], [1 => [2]]));
    }

    public function testAPlanReachedOnTwoWaysOrShownTwiceIsAddedOnce(): void
    {
        $sums = $this->added([4 => [1, 1]], [1 => [2, 3, 2], 2 => [4], 3 => [4]]);

        self::assertSame([1, 1], $sums[1]);
    }

    public function testPlansThatShowEachOtherAllHaveTheSameNumbers(): void
    {
        $sums = $this->added([1 => [1, 0], 2 => [2, 0], 3 => [0, 3]], [1 => [2], 2 => [3], 3 => [1, 3]]);

        self::assertSame([1 => [3, 3], 2 => [3, 3], 3 => [3, 3]], $sums);
    }

    public function testAPlanTheUserMayNotSeeAddsNothingNorDoesWhatIsOnlyBelowIt(): void
    {
        $counts = [1 => [1, 0], 2 => [2, 0], 3 => [4, 0], 4 => [8, 0]];
        // The plan 2 is hidden, 4 is also below 3
        $access = new Access(false, ['Berlin, München, Hamburg']);

        self::assertSame([1, 0], $this->added($counts, [1 => [2], 2 => [3]], $access)[1]);
        self::assertSame([13, 0], $this->added($counts, [1 => [2, 3], 2 => [4], 3 => [4]], $access)[1]);
    }

    public function testAPlanThatIsGoneAddsNothing(): void
    {
        self::assertSame([1 => [1, 0]], $this->added([1 => [1, 0]], [1 => [99]]));
    }

    /**
     * @param array<int, array{int, int}> $counts The critical problems and the warnings of each plan itself
     * @param array<int, list<int>> $shown The plans each plan shows
     *
     * @return array<int, array{int, int}>
     */
    private function added(array $counts, array $shown, ?Access $access = null): array
    {
        return array_map(
            fn(array $sum): array => [$sum['critical'], $sum['warning']],
            Problems::withPlans(
                array_map(fn(array $own): array => ['critical' => $own[0], 'warning' => $own[1]], $counts),
                $shown,
                [1 => 'Berlin', 2 => 'Nürnberg', 3 => 'München', 4 => 'Hamburg'],
                $access ?? new Access(false)
            )
        );
    }

    /**
     * @param array<int, array{critical: int, warning: int}> $counts Of the hosts and services
     * @param array<int, list<array{string, array<string, mixed>}>> $plans The type and settings of their elements
     * @param array<string, list<ExtensionHook>> $extensions
     *
     * @return array<int, array{critical: int, warning: int}>
     */
    private function counted(array $counts, array $plans, array $extensions): array
    {
        $elements = [];
        $planOf = [];
        $settings = [];
        foreach ($plans as $plan => $onIt) {
            foreach ($onIt as [$type, $stored]) {
                $id = count($elements) + 1;
                $elements[$id] = new Element($id, '', null, 'box', null, false, null, [], [], null, $type);
                $planOf[$id] = $plan;
                $settings[explode('-', $type)[0]]["element:$id"] = $stored;
            }
        }

        return Problems::withElements($counts, $elements, $planOf, $extensions, $settings, new FixedReadings());
    }

    /**
     * An extension whose elements show the state in their settings
     */
    private function lamps(): ExtensionHook
    {
        return new class extends ExtensionHook {
            /**
             * @param list<Item> $items
             */
            public function decorate(array $items, Readings $readings): void
            {
                foreach ($items as $item) {
                    if ($item->kind !== Kind::Element || ! is_string($item->settings['state'] ?? null)) {
                        continue;
                    }

                    $item->shows($item->settings['state'], ($item->settings['handled'] ?? null) === true);
                }
            }
        };
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function lamp(string $state, bool $handled = false): array
    {
        return ['mine-lamp', ['state' => $state, 'handled' => $handled]];
    }
}
