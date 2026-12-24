<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Web\FileCache;
use Icinga\Web\JavaScript;
use ipl\Web\Compat\CompatController;
use ipl\Web\Compat\ViewRenderer;
use Zend_Layout_Controller_Action_Helper_Layout;

/**
 * Sends the scripts of the module. module.js loads them when a plan is shown, so not every page of Icinga Web
 * gets them.
 */
final class ScriptController extends CompatController
{
    /** The scripts that draw a plan, the libraries first */
    private const PLAN = [
        'vendor/cytoscape.min.js',
        'vendor/elk.bundled.min.js',
        'vendor/cytoscape-elk.js',
        'constants.js',
        'shapes.js',
        'elements.js',
        'layout.js',
        'theme.js',
        'text.js',
        'rows.js',
        'label.js',
        'art.js',
        'paint.js',
        'renderer.js',
        'style.js',
        'image.js',
        'parts.js',
        'menu.js',
        'tip.js',
        'collapse.js',
        'pointer.js',
        'topology.js'
    ];

    /** The scripts of the edit mode */
    private const EDIT = ['drag.js', 'properties.js', 'hosts.js', 'marking.js', 'editor.js'];

    public function init(): void
    {
        // This is a script, not a page
        /** @var ViewRenderer $renderer */
        $renderer = $this->getHelper('viewRenderer');
        $renderer->setNoRender();
        /** @var Zend_Layout_Controller_Action_Helper_Layout $layout */
        $layout = $this->getHelper('layout');
        $layout->getLayoutInstance()->disableLayout();
    }

    public function planAction(): void
    {
        $this->send(self::PLAN);
    }

    public function editAction(): void
    {
        $this->send(self::EDIT);
    }

    /**
     * Sends the files as one script. The browser asks each time, and gets them again only if one has changed.
     *
     * @param list<string> $names
     */
    private function send(array $names): void
    {
        $dir = $this->Module()->getJsDir();
        $files = array_map(fn(string $name): string => $dir . DIRECTORY_SEPARATOR . $name, $names);
        $response = $this->getResponse()
            ->setHeader('Content-Type', 'application/javascript', true)
            ->setHeader('Cache-Control', 'public,no-cache,must-revalidate', true);
        if (FileCache::etagMatchesFiles($files) !== false) {
            $response->setHttpResponseCode(304);

            return;
        }

        $script = '';
        foreach ($files as $file) {
            // Each file gets its name for define(), like topology/labels
            $script .= JavaScript::optimizeDefine((string) file_get_contents($file), $file, $dir, 'topology') . "\n;\n";
        }

        $response->setHeader('ETag', '"' . FileCache::etagForFiles($files) . '"')->setBody($script);
    }
}
