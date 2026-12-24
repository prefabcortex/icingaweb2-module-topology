<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Module\Topology\Tests\Hook\ItemTest;
use InvalidArgumentException;

/**
 * A button above the plan that is on or off. The scripts of the extension are told when it is switched, see
 * doc/04-Extending.md.
 *
 * @see ItemTest
 */
final readonly class Button
{
    /**
     * @param string $name Lower case letters and digits. With the name of the module in front it is the parameter of
     *     the URL, like "mymodule-watch".
     * @param string $title What it does, shown when the mouse is on it
     * @param string $icon A name of Font Awesome
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $icon = 'circle'
    ) {
        if (preg_match('/^[a-z0-9]{1,30}$/', $name) !== 1) {
            throw new InvalidArgumentException("\"$name\" is not made of lower case letters and digits");
        }
    }
}
