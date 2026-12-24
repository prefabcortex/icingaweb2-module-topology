<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Module\Topology\Tests\Hook\ItemTest;
use InvalidArgumentException;

/**
 * A type of element an extension adds to the plans, like a dial. It is an element like any other: it can be
 * placed, grouped, connected and deleted. The extension sets what it shows with {@see Item::content()}, and a
 * script of the extension draws that, see doc/04-Extending.md.
 *
 * @see ItemTest
 */
final readonly class ElementType
{
    /**
     * @param string $name Lower case letters and digits. With the name of the module in front it is the name of the
     *     type everywhere else, like "topologygauges-dial".
     * @param string $label For the tools of the edit mode, like "Dial"
     * @param string $icon For the tools of the edit mode, a name of Font Awesome
     * @param list<Field> $fields The fields of the module its properties have
     * @param bool $resizable Whether the user sizes it by its corner. Its script gets that size.
     * @param bool $framed Whether the module draws its box. Without, its script draws all of it.
     * @param bool $fades Whether it fades with the rest when the plan shows the problems or what the mouse is on
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $icon = 'circle',
        public array $fields = [Field::Label],
        public bool $resizable = false,
        public bool $framed = true,
        public bool $fades = true
    ) {
        if (preg_match('/^[a-z0-9]{1,30}$/', $name) !== 1) {
            throw new InvalidArgumentException("\"$name\" is not made of lower case letters and digits");
        }
    }

    public function has(Field $field): bool
    {
        return in_array($field, $this->fields, true);
    }
}
