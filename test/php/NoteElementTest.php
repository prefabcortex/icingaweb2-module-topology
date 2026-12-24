<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\ProvidedHook;

use Icinga\Module\Topology\Hook\V1\Field;
use Icinga\Module\Topology\Hook\V1\FixedReadings;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\PlainSection;
use Icinga\Module\Topology\ProvidedHook\NoteElement;
use PHPUnit\Framework\TestCase;

final class NoteElementTest extends TestCase
{
    private const TYPE = 'topology-note';

    public function testItAddsOneTypeThatIsSizedHasNoFrameAndDoesNotFade(): void
    {
        $notes = new NoteElement();
        [$type] = $notes->types();

        self::assertCount(1, $notes->types());
        self::assertSame(['note', 'Note', 'note-sticky'], [$type->name, $type->label, $type->icon]);
        self::assertSame([true, false, false], [$type->resizable, $type->framed, $type->fades]);
        self::assertFalse($type->has(Field::Label));
        self::assertSame(['note.js'], $notes->scripts());
        self::assertFileExists(dirname(__DIR__, 2) . '/public/js/note.js');
    }

    public function testANoteShowsWhatIsStoredForItOtherItemsNothing(): void
    {
        $note = new Item(Kind::Element, 1, '', ['text' => 'Hi', 'paper' => 'pink', 'more' => 'x'], type: self::TYPE);
        $empty = new Item(Kind::Element, 2, '', type: self::TYPE);
        $others = [
            new Item(Kind::Plan, 1, 'Core', ['text' => 'no']),
            new Item(Kind::Element, 3, 'web01', ['text' => 'no']),
            new Item(Kind::Element, 4, '', ['text' => 'no'], type: 'other-note'),
            new Item(Kind::Group, 5, 'DMZ'),
            new Item(Kind::Connection, 6, 'uplink')
        ];

        (new NoteElement())->decorate([$note, $empty, ...$others], new FixedReadings());

        self::assertSame(['text' => 'Hi', 'paper' => 'pink'], $note->added()['content']);
        self::assertSame([], $empty->added()['content']);
        foreach ($others as $other) {
            self::assertNull($other->added()['content']);
            self::assertTrue($other->look()->isEmpty());
        }
    }

    public function testOnlyANoteHasTheFields(): void
    {
        $notes = new NoteElement();
        $section = new PlainSection();
        $notes->fields($section, new Item(Kind::Element, 1, 'web01'));
        $notes->fields($section, new Item(Kind::Plan, 1, 'Core'));
        self::assertSame([], $section->names());

        $item = new Item(Kind::Element, 1, '', ['title' => 'Backup', 'paper' => 'green'], type: self::TYPE);
        $notes->fields($section, $item);

        self::assertSame(['title', 'text', 'paper', 'icon'], $section->names());
        self::assertSame(['Backup', 'green'], [$section->value('title'), $section->value('paper')]);
        self::assertCount(1, $section->hints());
    }

    public function testTheFieldsRefuseWhatIsTooLong(): void
    {
        $fields = function (array $sent): PlainSection {
            $section = new PlainSection($sent);
            (new NoteElement())->fields($section, new Item(Kind::Element, 1, '', type: self::TYPE));

            return $section;
        };

        self::assertSame([], $fields(['title' => 'Backup', 'icon' => 'circle-info'])->errors());
        self::assertSame([], $fields(['title' => '', 'text' => '', 'icon' => ''])->errors());
        self::assertNotSame([], $fields(['title' => str_repeat('a', 81)])->errors());
        self::assertNotSame([], $fields(['text' => str_repeat('a', 2001)])->errors());
        self::assertNotSame([], $fields(['paper' => 'black'])->errors());
    }

    public function testWhatIsStoredIsCleanedAndOnlyForANote(): void
    {
        $notes = new NoteElement();
        $values = ['title' => ' Backup ', 'text' => "a\r\nb", 'paper' => 'yellow', 'icon' => null];

        self::assertSame(
            ['title' => 'Backup', 'text' => "a\nb"],
            $notes->settings($values, new Item(Kind::Element, 1, '', type: self::TYPE))
        );
        self::assertSame([], $notes->settings($values, new Item(Kind::Element, 1, 'web01')));
        self::assertSame([], $notes->settings($values, new Item(Kind::Plan, 1, 'Core')));
    }

    public function testACopiedNoteKeepsWhatItShows(): void
    {
        self::assertSame(['text' => 'Hi'], (new NoteElement())->copied(['text' => 'Hi'], ['element' => [1 => 9]]));
    }
}
