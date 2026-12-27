<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Common;

use Icinga\Module\Topology\Plan\Snapshot;
use ipl\Html\Html;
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
        // Loaded into a modal or beside the plan, a form without action would go to the page around it
        $form->setAction(Url::fromRequest()->getAbsoluteUrl());
        $this->addContent($form->handleRequest($this->getServerRequest()));
    }

    /**
     * Saves a hidden form of the edit mode, the JavaScript that sends it only needs to know whether it worked
     *
     * @param string $error What is answered if the form is not valid
     */
    private function saveAndAnswer(Form $form, string $error): void
    {
        $form->handleRequest($this->getServerRequest());
        if (! $form->hasBeenSubmitted() || ! $form->isValid()) {
            $this->httpBadRequest($error);
        }

        $this->getResponse()->json()->sendResponse();
    }

    /**
     * The title above the properties, the narrow sidebar has no tabs
     */
    private function heading(string $title): void
    {
        $this->setTitle($title);
        $this->addContent(Html::tag('h2', $title));
    }

    /**
     * Saves the plan before the properties change it, called once their form is valid
     */
    private function snapshotBefore(int $plan): void
    {
        Snapshot::before(Database::get(), $plan, $this->editSession());
    }

    /**
     * The edit session, in the URL of the properties and of the snapshots
     */
    private function editSession(): ?string
    {
        $session = $this->params->get('session');

        return is_string($session) ? $session : null;
    }
}
