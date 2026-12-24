<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Topology\Tests\Label\NoteTest;

/**
 * What a note shows. Stored as the settings of its element and sent to note.js as it is.
 *
 * @see NoteTest
 */
final readonly class Note
{
    /** How long a title and a text can be, in letters */
    public const MAX_TITLE = 80;

    public const MAX_TEXT = 2000;

    /**
     * @param string $icon A name of Font Awesome, shown beside the title
     */
    public function __construct(
        public string $title = '',
        public string $text = '',
        public Paper $paper = Paper::Yellow,
        public string $icon = ''
    ) {
    }

    /**
     * A note from what is stored or what its fields hold. What does not fit is left out or cut, so a note is
     * always shown.
     *
     * @param array<string, mixed> $values
     */
    public static function from(array $values): self
    {
        $string = fn(string $name): string => is_string($values[$name] ?? null) ? $values[$name] : '';

        return new self(
            mb_substr(trim(self::clean($string('title'), false)), 0, self::MAX_TITLE),
            mb_substr(trim(self::clean($string('text'), true)), 0, self::MAX_TEXT),
            Paper::tryFrom($string('paper')) ?? Paper::Yellow,
            trim($string('icon'))
        );
    }

    /**
     * Only what is set, an empty note is nothing
     *
     * @return array{title?: string, text?: string, paper?: string, icon?: string}
     */
    public function toArray(): array
    {
        return array_filter([
            'title' => $this->title,
            'text'  => $this->text,
            'paper' => $this->paper === Paper::Yellow ? '' : $this->paper->value,
            'icon'  => $this->icon
        ], fn(string $value): bool => $value !== '');
    }

    /**
     * Text with the same line breaks everywhere and without what is not seen: control characters would end up
     * in the canvas as boxes
     */
    private static function clean(string $text, bool $lines): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", mb_scrub($text));
        $text = (string) preg_replace('/[^\P{C}\n\x{200D}]+/u', ' ', $text);

        return $lines ? $text : str_replace("\n", ' ', $text);
    }
}
