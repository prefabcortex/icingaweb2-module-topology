<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use ipl\Web\Url;

/**
 * For the controllers that take forms
 */
trait HandlesForms
{
    /**
     * Shows a form, or saves it if it was sent
     */
    private function show(Form $form): void
    {
        // Loaded into a modal, a form without action would go to the page around it
        $form->setAction(Url::fromRequest()->getAbsoluteUrl());
        $this->addContent($form->handleRequest($this->getServerRequest()));
    }
}
