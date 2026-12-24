<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Widget;

use Icinga\Module\Topology\Plan\Plan;
use Icinga\Module\Topology\Plan\View;
use ipl\Html\BaseHtmlElement;
use ipl\Html\Html;
use ipl\Html\ValidHtml;
use ipl\I18n\Translation;
use ipl\Web\Url;
use ipl\Web\Widget\Icon;
use ipl\Web\Widget\Link;

/**
 * The buttons above the plan: how it is shown. The URL has a setting only if it differs from the saved one.
 */
final class PlanControls extends BaseHtmlElement
{
    use Translation;

    /** @var array<string, mixed> */
    protected $defaultAttributes = ['class' => 'topology-controls'];

    /** @var string */
    protected $tag = 'div';

    /**
     * @param View $view How the plan is shown now
     * @param View $saved How it is shown without parameters
     * @param Url $url The URL of the page
     */
    public function __construct(
        private readonly Plan $plan,
        private readonly View $view,
        private readonly View $saved,
        private readonly Url $url
    ) {
        $this->translationDomain = 'topology';
    }

    protected function assemble(): void
    {
        $this->addHtml(
            $this->choice(
                $this->toggle('worst', 'triangle-exclamation', $this->translate(
                    'Worst state: color hosts that are up by their worst service, an unhandled problem first'
                )),
                $this->toggle('focus', 'crosshairs', $this->translate('Focus problems: fade everything that is fine')),
                $this->toggle('highlight', 'highlighter', $this->translate(
                    'Highlight: fade everything but what the mouse is on'
                ))
            ),
            $this->choice(
                $this->option('lines', 'curved', 'bezier-curve', $this->translate('Curved')),
                $this->option('lines', 'straight', 'minus', $this->translate('Straight')),
                $this->option('lines', 'angular', 'stairs', $this->translate('Angular'))
            ),
            $this->choice(
                $this->option('direction', 'right', 'arrow-right', $this->translate('Left to right')),
                $this->option('direction', 'down', 'arrow-down', $this->translate('Top to bottom'))
            )
        );

        if ($this->plan->groups !== []) {
            $groups = array_keys($this->plan->groups);
            $this->addHtml($this->choice(
                $this->button(
                    'down-left-and-up-right-to-center',
                    $this->collapseUrl($groups),
                    array_diff($groups, $this->view->collapse) === [],
                    $this->translate('Collapse all groups')
                ),
                $this->button(
                    'up-right-and-down-left-from-center',
                    $this->collapseUrl([]),
                    array_intersect($groups, $this->view->collapse) === [],
                    $this->translate('Expand all groups')
                )
            ));
        }

        // The menu of the right mouse button has them too, with the label as text, see menu.js
        $this->addHtml($this->choice(
            Html::tag(
                'button',
                [
                    'type'       => 'button',
                    'class'      => ['control-button', 'topology-download'],
                    'title'      => $this->translate('Download the whole plan as an image'),
                    'data-label' => $this->translate('Download image')
                ],
                new Icon('download')
            ),
            Html::tag(
                'button',
                [
                    'type'       => 'button',
                    'class'      => ['control-button', 'topology-fit'],
                    'title'      => $this->translate('Show the whole plan, also by double-clicking an empty spot'),
                    'data-label' => $this->translate('Show the whole plan')
                ],
                new Icon('expand')
            )
        ));
    }

    private function choice(ValidHtml ...$buttons): ValidHtml
    {
        return Html::tag('span', ['class' => 'topology-choice'], $buttons);
    }

    private function toggle(string $param, string $icon, string $title): Link
    {
        $active = $this->view->toParams()[$param];
        $default = $this->saved->toParams()[$param];

        return $this->button(
            $icon,
            $active === $default ? $this->url->with($param, $default === 0 ? 1 : 0) : $this->url->getUrlWithout($param),
            (bool) $active,
            $title
        );
    }

    private function option(string $param, string $value, string $icon, string $title): Link
    {
        return $this->button(
            $icon,
            $value === $this->saved->toParams()[$param]
                ? $this->url->getUrlWithout($param)
                : $this->url->with($param, $value),
            $value === $this->view->toParams()[$param],
            $title
        );
    }

    private function button(string $icon, Url $url, bool $active, string $title): Link
    {
        return new Link(new Icon($icon), $url, [
            'class' => array_filter(['control-button', $active ? 'active' : null]),
            'title' => $title
        ]);
    }

    /**
     * @param list<int> $groups
     */
    private function collapseUrl(array $groups): Url
    {
        $default = $this->saved->collapse;
        sort($groups);
        sort($default);

        // An empty parameter means none
        return $groups === $default
            ? $this->url->getUrlWithout('collapse')
            : $this->url->with('collapse', implode(',', $groups));
    }
}
