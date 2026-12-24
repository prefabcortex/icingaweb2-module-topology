<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Extension\Picture;
use ipl\Web\Compat\CompatController;

/**
 * Sends a picture that belongs to a plan the user may see, see {@see Picture}
 */
final class PictureController extends CompatController
{
    public function indexAction(): never
    {
        $id = $this->params->getRequired('id');
        $picture = is_string($id) ? Picture::ofVisiblePlan(Database::get(), Access::ofUser(), $id) : null;
        if ($picture === null) {
            $this->httpNotFound($this->translate('Not found'));
        }

        // An SVG can have scripts. In an image they never run, and opened itself it is a download.
        $this->getResponse()
            ->setHeader('Content-Type', $picture['type'], true)
            ->setHeader('Content-Disposition', 'attachment', true)
            ->setHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox", true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            // Another picture has another id
            ->setHeader('Cache-Control', 'private, max-age=31536000, immutable', true)
            ->setBody($picture['content'])
            ->sendResponse();

        exit;
    }
}
