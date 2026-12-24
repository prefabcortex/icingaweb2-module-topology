<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

/**
 * How the line of a connection or the frame of an element or group is drawn
 */
enum LineStyle: string
{
    case Solid = 'solid';
    case Dashed = 'dashed';
    case Dotted = 'dotted';
}
