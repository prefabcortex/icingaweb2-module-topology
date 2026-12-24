<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

/**
 * What an item of a plan is. The plan itself is one too: it has settings and actions, but no looks.
 */
enum Kind: string
{
    case Plan = 'plan';
    case Element = 'element';
    case Group = 'group';
    case Connection = 'connection';
}
