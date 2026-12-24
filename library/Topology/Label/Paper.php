<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

/**
 * The color of the paper of a note. note.js has the colors for light and dark plans.
 */
enum Paper: string
{
    case Yellow = 'yellow';
    case Orange = 'orange';
    case Pink = 'pink';
    case Purple = 'purple';
    case Blue = 'blue';
    case Green = 'green';
}
