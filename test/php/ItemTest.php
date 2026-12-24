<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Hook;

use Icinga\Module\Topology\Hook\V1\Action;
use Icinga\Module\Topology\Hook\V1\Button;
use Icinga\Module\Topology\Hook\V1\Color;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\Field;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ItemTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function refusedActions(): array
    {
        return [
            'a script'          => ['Run', 'javascript:alert(1)'],
            'data'              => ['Run', 'data:text/html,<script>alert(1)</script>'],
            'a path'            => ['Run', '/icingaweb2/dashboard'],
            'spaces'            => ['Run', 'https://example.com/a b'],
            'no label'          => ['  ', 'https://example.com'],
            'a script in front' => ['Run', " javascript:alert(1)//https://example.com"]
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedNames(): array
    {
        return ['empty' => [''], 'upper case' => ['Note'], 'a dash' => ['my-note'], 'a space' => ['my note'],
            'too long' => [str_repeat('a', 31)], 'a selector' => ['a.b']];
    }

    public function testAnItemHasNothingAddedAtFirst(): void
    {
        $item = new Item(Kind::Plan, 4, 'Core');

        self::assertSame('plan:4', $item->key());
        self::assertSame(
            ['rows' => [], 'badges' => [], 'tips' => [], 'actions' => [], 'content' => null, 'shown' => null,
                'opens' => null, 'acts' => []],
            $item->added()
        );
        self::assertTrue($item->look()->isEmpty());
    }

    public function testAStateIsOneThePlanKnowsAndOnlyAProblemIsHandled(): void
    {
        $item = new Item(Kind::Element, 1, 'Servers', type: 'sample-card');

        self::assertSame(['state' => 'down', 'handled' => true], $item->shows('down', true)->added()['shown']);
        self::assertSame(['state' => 'ok', 'handled' => false], $item->shows('ok', true)->added()['shown']);
        self::assertSame(['state' => 'pending', 'handled' => false], $item->shows('pending', true)->added()['shown']);

        $this->expectException(InvalidArgumentException::class);
        $item->shows('broken');
    }

    public function testAnActionOfAClickHasAnIdentifierAndOffersItOnce(): void
    {
        $item = (new Item(Kind::Element, 1, 'Check', type: 'sample-card'))->acts('check')->acts('check', 'Sure?');

        self::assertSame([['name' => 'check', 'confirm' => 'Sure?']], $item->added()['acts']);

        $this->expectException(InvalidArgumentException::class);
        $item->acts('Check now');
    }

    public function testRowsBadgesAndTipsAreKeptInOrderUpToTheirMost(): void
    {
        $item = new Item(Kind::Element, 1, 'web01');
        for ($i = 0; $i < 20; $i++) {
            $item->row("row $i", (string) $i)->badge("b$i", Color::Red)->tip("tip $i", (string) $i);
        }

        $added = $item->added();
        self::assertCount(Item::MAX_ROWS, $added['rows']);
        self::assertSame(['name' => 'row 0', 'value' => '0'], $added['rows'][0]);
        self::assertCount(Item::MAX_BADGES, $added['badges']);
        self::assertSame(['text' => 'b0', 'color' => 'red'], $added['badges'][0]);
        self::assertCount(Item::MAX_TIPS, $added['tips']);
        self::assertSame(['name' => 'tip 0', 'value' => '0'], $added['tips'][0]);
    }

    public function testABadgeIsShortAndNeverEmpty(): void
    {
        $item = (new Item(Kind::Element, 1, 'web01'))->badge('   ')->badge('  ' . str_repeat('ä', 50));

        self::assertSame([['text' => str_repeat('ä', 20), 'color' => 'gray']], $item->added()['badges']);
    }

    public function testALongTipIsCut(): void
    {
        $item = (new Item(Kind::Element, 1, 'web01'))->tip('Contact', str_repeat('ä', 500));

        self::assertSame([['name' => 'Contact', 'value' => str_repeat('ä', 200)]], $item->added()['tips']);
    }

    public function testTheContentMustFitIntoJson(): void
    {
        $item = (new Item(Kind::Element, 1, '', type: 'notes-note'))->content(['text' => '<b>Hi</b>', 'n' => [1, 2]]);
        self::assertSame(['text' => '<b>Hi</b>', 'n' => [1, 2]], $item->added()['content']);

        $this->expectException(InvalidArgumentException::class);
        $item->content(['text' => "\xB1\x31"]);
    }

    public function testAnActionOpensAnAddressWithHttpOrAPageOfIcingaWeb(): void
    {
        $item = (new Item(Kind::Connection, 2, 'uplink'))->action('Wiki', 'https://wiki.example.com/a?b=c', 'book');

        self::assertSame(
            [['label' => 'Wiki', 'url' => 'https://wiki.example.com/a?b=c', 'icon' => 'book']],
            array_map(fn(Action $action): array => $action->jsonSerialize(), $item->added()['actions'])
        );
    }

    #[DataProvider('refusedActions')]
    public function testOtherAddressesAndEmptyLabelsAreRefused(string $label, string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Action($label, $url);
    }

    public function testATypeHasTheLabelFieldAndAFrameByDefault(): void
    {
        $type = new ElementType('note', 'Note');

        self::assertTrue($type->has(Field::Label));
        self::assertFalse($type->has(Field::Host));
        self::assertSame([false, true, true, 'circle'], [$type->resizable, $type->framed, $type->fades, $type->icon]);
        self::assertFalse((new ElementType('note', 'Note', fields: []))->has(Field::Label));
    }

    #[DataProvider('refusedNames')]
    public function testTheNameOfATypeIsMadeOfLowerCaseLettersAndDigits(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ElementType($name, 'Note');
    }

    #[DataProvider('refusedNames')]
    public function testTheNameOfAButtonIsMadeOfLowerCaseLettersAndDigits(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Button($name, 'Follow the problems');
    }
}
