<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use Icinga\Module\Topology\Label\Note;
use Icinga\Module\Topology\Label\Paper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NoteTest extends TestCase
{
    /**
     * @return array<string, array{mixed}>
     */
    public static function unknown(): array
    {
        return [
            'another color' => [['paper' => 'black']],
            'no text'       => [['paper' => ['blue'], 'title' => 5, 'text' => null, 'icon' => true]]
        ];
    }

    public function testANoteWithoutAnythingIsYellowAndStoresNothing(): void
    {
        $note = Note::from([]);

        self::assertSame(['', '', Paper::Yellow, ''], [$note->title, $note->text, $note->paper, $note->icon]);
        self::assertSame([], $note->toArray());
    }

    public function testOnlyWhatIsSetIsStored(): void
    {
        $values = ['title' => 'Backup', 'text' => "Line 1\nLine 2", 'paper' => 'blue', 'icon' => 'circle-info'];

        self::assertSame($values, Note::from($values)->toArray());
        self::assertSame(['text' => 'Hi'], Note::from(['text' => 'Hi', 'paper' => 'yellow', 'icon' => ''])->toArray());
    }

    public function testTextStaysTextWhateverItLooksLike(): void
    {
        $hostile = '<script>alert(1)</script> <img src=x onerror=alert(1)> {{7*7}} \'"; DROP TABLE plan; --';

        self::assertSame($hostile, Note::from(['text' => $hostile])->text);
        self::assertSame('<b>Hi</b>', Note::from(['title' => '<b>Hi</b>'])->title);
    }

    public function testEmojiAndOtherScriptsAreKept(): void
    {
        $text = "Grüße 👨‍👩‍👧 – 日本語 ✅";

        self::assertSame($text, Note::from(['text' => $text])->text);
    }

    public function testLineBreaksAreTheSameEverywhereAndATitleHasNone(): void
    {
        self::assertSame("a\nb\nc", Note::from(['text' => "a\r\nb\rc"])->text);
        self::assertSame('a b', Note::from(['title' => "a\nb"])->title);
    }

    public function testWhatIsNotSeenIsRemoved(): void
    {
        self::assertSame('a b c', Note::from(['text' => "a\x00b\x1B\tc"])->text);
        self::assertSame('ab', Note::from(['text' => "  \n ab \n "])->text);
        // Not valid UTF-8
        self::assertSame('a?', Note::from(['text' => "a\xB1"])->text);
    }

    public function testATitleAndATextAreCutToTheirLengthInLetters(): void
    {
        $note = Note::from(['title' => str_repeat('ä', 500), 'text' => str_repeat('👍', 5000)]);

        self::assertSame(Note::MAX_TITLE, mb_strlen($note->title));
        self::assertSame(Note::MAX_TEXT, mb_strlen($note->text));
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('unknown')]
    public function testWhatIsUnknownIsLeftOut(array $values): void
    {
        self::assertSame([], Note::from($values)->toArray());
    }
}
