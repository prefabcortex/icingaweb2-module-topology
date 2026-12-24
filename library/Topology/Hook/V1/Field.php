<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

/**
 * The fields of the module in the properties of an element, see {@see ElementType}
 */
enum Field: string
{
    case Label = 'label';
    case Icon = 'icon';
    case Shape = 'shape';
    /** The host and whether its address is shown. With it, the element has the state of the host. */
    case Host = 'host';
    /** The performance data above the element and in it */
    case Values = 'values';
    case Trend = 'trend';
}
