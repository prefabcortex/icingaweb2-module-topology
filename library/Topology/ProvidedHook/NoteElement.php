<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\ProvidedHook;

use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Hook\V1\Section;
use Icinga\Module\Topology\Label\Note;
use Icinga\Module\Topology\Label\Paper;
use Icinga\Module\Topology\Tests\ProvidedHook\NoteElementTest;
use ipl\I18n\Translation;
use ipl\Validator\StringLengthValidator;

/**
 * A sticky note as an element: a title and a text on colored paper. The module adds it the way an extension
 * would, public/js/note.js draws it.
 *
 * @see NoteElementTest
 */
final class NoteElement extends ExtensionHook
{
    use Translation;

    /** In the plans it is "topology-note" */
    public const TYPE = 'note';

    public function __construct()
    {
        $this->translationDomain = 'topology';
    }

    public function label(): string
    {
        return $this->translate('Note');
    }

    /**
     * @return list<ElementType>
     */
    public function types(): array
    {
        // It draws its own paper, and it is still read while the plan shows the problems only
        return [new ElementType(
            self::TYPE,
            $this->translate('Note'),
            'note-sticky',
            fields: [],
            resizable: true,
            framed: false,
            fades: false
        )];
    }

    /**
     * @return list<string>
     */
    public function scripts(): array
    {
        return ['note.js'];
    }

    /**
     * @param list<Item> $items
     */
    public function decorate(array $items, Readings $readings): void
    {
        foreach ($items as $item) {
            if (! $this->isNote($item)) {
                continue;
            }

            $item->content(Note::from($item->settings)->toArray());
        }
    }

    public function fields(Section $section, Item $item): void
    {
        if (! $this->isNote($item)) {
            return;
        }

        $note = Note::from($item->settings);
        $section->add('text', 'title', [
            'label'      => $this->translate('Title'),
            'value'      => $note->title,
            'validators' => [new StringLengthValidator(['max' => Note::MAX_TITLE])]
        ]);
        $section->add('textarea', 'text', [
            'label'      => $this->translate('Text'),
            'value'      => $note->text,
            'rows'       => 6,
            'validators' => [new StringLengthValidator(['max' => Note::MAX_TEXT])]
        ]);
        $section->add('select', 'paper', [
            'label'   => $this->translate('Color'),
            'value'   => $note->paper->value,
            'options' => [
                Paper::Yellow->value => $this->translate('Yellow'),
                Paper::Orange->value => $this->translate('Orange'),
                Paper::Pink->value   => $this->translate('Pink'),
                Paper::Purple->value => $this->translate('Purple'),
                Paper::Blue->value   => $this->translate('Blue'),
                Paper::Green->value  => $this->translate('Green')
            ]
        ]);
        $section->addIcon('icon', ['value' => $note->icon]);
        $section->addHint($this->translate('Drag the corner of the note to size it.'));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{title?: string, text?: string, paper?: string, icon?: string}
     */
    public function settings(array $values, Item $item): array
    {
        return $this->isNote($item) ? Note::from($values)->toArray() : [];
    }

    private function isNote(Item $item): bool
    {
        return $item->type === 'topology-' . self::TYPE;
    }
}
