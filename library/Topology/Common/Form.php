<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use ipl\Web\Compat\CompatForm;

/**
 * Icinga sets the translation domain for controllers only, forms would look in "icinga"
 */
abstract class Form extends CompatForm
{
    protected ?string $translationDomain = 'topology';
}
