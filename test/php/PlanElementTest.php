<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\ProvidedHook;

use Closure;
use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Hook\V1\FixedReadings;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\PlainSection;
use Icinga\Module\Topology\Hook\V1\Section;
use Icinga\Module\Topology\Plan\Plans;
use Icinga\Module\Topology\ProvidedHook\PlanElement;
use ipl\Html\Contract\FormElement;
use ipl\Html\FormElement\HiddenElement;
use ipl\Web\Url;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PlanElementTest extends TestCase
{
    public function testAPlanShowsItsNameAndProblemsAndOpensIt(): void
    {
        $bad = $this->tile(1, ['plan' => 1]);
        $warning = $this->tile(2, ['plan' => 2]);
        $fine = $this->tile(3, ['plan' => '3']);
        $this->hook()->decorate([$bad, $warning, $fine], new FixedReadings());

        self::assertSame(['name' => 'Berlin', 'critical' => 4, 'warning' => 2], $bad->added()['content']);
        self::assertSame(['state' => 'critical', 'handled' => false], $bad->added()['shown']);
        self::assertSame('/topology?plan=1', $bad->added()['opens']);
        self::assertSame('warning', $warning->added()['shown']['state'] ?? null);
        self::assertSame(['name' => 'München', 'critical' => 0, 'warning' => 0], $fine->added()['content']);
        self::assertSame('ok', $fine->added()['shown']['state'] ?? null);
    }

    public function testAPlanThatIsNotChosenOrGoneSaysSo(): void
    {
        $empty = $this->tile(1, []);
        $gone = $this->tile(2, ['plan' => 99]);
        $odd = $this->tile(3, ['plan' => 'Berlin']);
        $this->hook()->decorate([$empty, $gone, $odd], new FixedReadings());

        self::assertSame(['hint' => 'Choose a plan'], $empty->added()['content']);
        self::assertSame(['hint' => 'This plan is gone'], $gone->added()['content']);
        self::assertSame(['hint' => 'Choose a plan'], $odd->added()['content']);
        self::assertNull($gone->added()['shown']);
        self::assertNull($gone->added()['opens']);
    }

    public function testAPlanTheUserMayNotSeeShowsNeitherItsNameNorItsProblems(): void
    {
        $hidden = $this->tile(1, ['plan' => 1]);
        $seen = $this->tile(2, ['plan' => 2]);
        $this->hook(new Access(false, ['N*']))->decorate([$hidden, $seen], new FixedReadings());

        self::assertSame(['hint' => 'You may not see this plan'], $hidden->added()['content']);
        self::assertNull($hidden->added()['shown']);
        self::assertNull($hidden->added()['opens']);
        self::assertSame('Nürnberg', $seen->added()['content']['name'] ?? null);
    }

    public function testOtherElementsAreLeftAloneAndThePlansAreNotAsked(): void
    {
        $host = new Item(Kind::Element, 1, 'web01', ['plan' => 1]);
        $note = new Item(Kind::Element, 2, '', ['plan' => 1], type: 'topology-note');
        $hook = new PlanElement(new class implements Plans {
            /**
             * @return array<int, string>
             */
            public function names(): array
            {
                throw new RuntimeException('Not needed');
            }

            /**
             * @return array<int, array{critical: int, warning: int}>
             */
            public function problems(): array
            {
                throw new RuntimeException('Not needed');
            }

            public function planOf(int $element): ?int
            {
                throw new RuntimeException('Not needed');
            }

            public function url(int $plan): Url
            {
                throw new RuntimeException('Not needed');
            }
        }, new Access(false));
        $hook->decorate([$host, $note], new FixedReadings());

        $section = new PlainSection();
        $hook->fields($section, $host);

        self::assertNull($host->added()['content']);
        self::assertNull($note->added()['content']);
        self::assertNull($section->value('plan'));
        self::assertSame([], $hook->settings(['plan' => '1'], $host));
    }

    public function testThePlanToChooseIsOneTheUserMaySeeAndNotThePlanItself(): void
    {
        // The element 5 is on the plan 2
        $hook = $this->hook(new Access(false, ['Berlin, Nürnberg']));
        $tile = $this->tile(5, []);

        self::assertSame(['plan' => 1], $hook->settings(['plan' => '1'], $tile));
        self::assertSame([], $hook->settings(['plan' => '2'], $tile));
        self::assertSame([], $hook->settings(['plan' => '3'], $tile));
        self::assertSame([], $hook->settings(['plan' => '99'], $tile));
        self::assertSame([], $hook->settings(['plan' => ''], $tile));
        self::assertSame([], $hook->settings(['plan' => ['1']], $tile));
    }

    public function testAPlanTheUserMayNotSeeStaysChosenWithoutItsName(): void
    {
        $hook = $this->hook(new Access(false, ['Berlin, Nürnberg']));
        $tile = $this->tile(5, ['plan' => 3]);
        $section = new PlainSection(['plan' => '3']);
        $hook->fields($section, $tile);
        $own = new PlainSection(['plan' => '2']);
        $hook->fields($own, $tile);

        self::assertSame('3', $section->value('plan'));
        self::assertSame([], $section->errors());
        self::assertNotSame([], $own->errors());
        self::assertSame(['plan' => 3], $hook->settings(['plan' => '3'], $tile));
        self::assertSame(
            ['' => 'No plan', 1 => 'Berlin', 3 => 'A plan you may not see'],
            $this->options($hook, $tile)
        );
    }

    /**
     * @return mixed The plans the properties offer
     */
    private function options(PlanElement $hook, Item $tile): mixed
    {
        $offered = null;
        $section = $this->createMock(Section::class);
        $section->method('add')->willReturnCallback(
            function (string $type, string $name, array $options) use (&$offered): FormElement {
                $offered = $options['options'] ?? null;

                return new HiddenElement($name);
            }
        );
        $hook->fields($section, $tile);

        return $offered;
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function tile(int $id, array $settings): Item
    {
        return new Item(Kind::Element, $id, '', $settings, type: 'topology-plan');
    }

    private function hook(?Access $access = null): PlanElement
    {
        $url = function (int $plan): Url {
            $url = self::createStub(Url::class);
            $url->method('getAbsoluteUrl')->willReturn("/topology?plan=$plan");

            return $url;
        };

        return new PlanElement(new class ($url) implements Plans {
            /**
             * @param Closure(int): Url $url
             */
            public function __construct(private readonly Closure $url)
            {
            }

            /**
             * @return array<int, string>
             */
            public function names(): array
            {
                return [1 => 'Berlin', 2 => 'Nürnberg', 3 => 'München'];
            }

            /**
             * @return array<int, array{critical: int, warning: int}>
             */
            public function problems(): array
            {
                return [1 => ['critical' => 4, 'warning' => 2], 2 => ['critical' => 0, 'warning' => 1]];
            }

            public function planOf(int $element): ?int
            {
                return $element === 5 ? 2 : null;
            }

            public function url(int $plan): Url
            {
                return ($this->url)($plan);
            }
        }, $access ?? new Access(false));
    }
}
