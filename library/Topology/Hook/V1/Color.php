<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

/**
 * The colors a look can have. Each theme and mode of Icinga Web has its own shade of them.
 */
enum Color: string
{
    case Green = 'green';
    case Yellow = 'yellow';
    case Red = 'red';
    case Purple = 'purple';
    case Blue = 'blue';
    case Gray = 'gray';
}
