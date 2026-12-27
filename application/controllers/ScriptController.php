<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Controllers;

use Icinga\Module\Topology\Extension\Extensions;
use Icinga\Web\FileCache;
use Icinga\Web\JavaScript;
use ipl\Web\Compat\CompatController;
use ipl\Web\Compat\ViewRenderer;
use Zend_Layout_Controller_Action_Helper_Layout;

/**
 * Sends the scripts of the module. module.js loads them when a plan is shown, so not every page of Icinga Web
 * gets them. The scripts of the extensions come with those of the plan, see ExtensionHook::scripts().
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
        'theme.js',
        'text.js',
        'rows.js',
        'looks.js',
        'label.js',
        'tools.js',
        'extension.js',
        'layers.js',
        'layout.js',
        'typed.js',
        'art.js',
        'paint.js',
        'renderer.js',
        'style.js',
        'image.js',
        'parts.js',
        'menu.js',
        'tip.js',
        'collapse.js',
        'act.js',
        'pointer.js',
        'shown.js',
        'topology.js'
    ];

    /** The scripts of the edit mode */
    private const EDIT = [
        'drag.js', 'resize.js', 'moving.js', 'properties.js', 'picker.js', 'hosts.js', 'marking.js', 'sidebar.js',
        'editor.js'
    ];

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
        // The last script of the module draws, those of the extensions are there before
        $this->send(
            array_slice(self::PLAN, 0, -1),
            Extensions::scripts(Extensions::all()),
            array_slice(self::PLAN, -1)
        );
    }

    public function editAction(): void
    {
        $this->send(self::EDIT);
    }

    /**
     * Sends the files as one script. The browser asks each time, and gets them again only if one has changed.
     *
     * @param list<string> $names Of the module
     * @param list<array{string, string, string}> $extensions The scripts of the extensions, see Extensions::scripts()
     * @param list<string> $last Of the module, after those of the extensions
     */
    private function send(array $names, array $extensions = [], array $last = []): void
    {
        $dir = $this->Module()->getJsDir();
        // Each with the folder and module it is named after for define(), like topology/labels
        $own = fn(string $name): array => [$dir . DIRECTORY_SEPARATOR . $name, $dir, 'topology'];
        $sources = [...array_map($own, $names), ...$extensions, ...array_map($own, $last)];
        $files = array_column($sources, 0);
        $response = $this->getResponse()
            ->setHeader('Content-Type', 'application/javascript', true)
            ->setHeader('Cache-Control', 'public,no-cache,must-revalidate', true);
        if (FileCache::etagMatchesFiles($files) !== false) {
            $response->setHttpResponseCode(304);

            return;
        }

        $script = '';
        foreach ($sources as [$file, $folder, $module]) {
            $script .= JavaScript::optimizeDefine((string) file_get_contents($file), $file, $folder, $module) . "\n;\n";
        }

        $response->setHeader('ETag', '"' . FileCache::etagForFiles($files) . '"')->setBody($script);
    }
}
