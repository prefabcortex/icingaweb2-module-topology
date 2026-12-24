<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use ipl\Web\Url;
use ipl\Web\Widget\Icon;
use ipl\Web\Widget\Link;

/**
 * A button that opens its page in a modal
 */
final class ModalLink extends Link
{
    public function __construct(string $label, Url $url, string $icon = 'plus')
    {
        parent::__construct(
            [new Icon($icon), $label],
            $url,
            ['class' => 'control-button', 'data-icinga-modal' => true, 'data-no-icinga-ajax' => true]
        );
    }
}
