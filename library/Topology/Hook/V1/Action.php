<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

use Icinga\Module\Topology\Tests\Hook\ItemTest;
use InvalidArgumentException;
use ipl\Web\Url;
use JsonSerializable;

/**
 * An entry in the menu of the right mouse button that opens a page
 *
 * @see ItemTest
 */
final readonly class Action implements JsonSerializable
{
    private string $url;

    /**
     * @param Url|string $url A page of Icinga Web, it opens beside the plan. As text an address with http or https,
     *     that opens in a new tab.
     * @param ?string $icon A name of Font Awesome
     */
    public function __construct(private string $label, Url|string $url, private ?string $icon = null)
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('An action needs a label');
        }

        if (is_string($url) && preg_match('~^https?://[^\s]+$~i', $url) !== 1) {
            throw new InvalidArgumentException('Not an address with http or https');
        }

        $this->url = is_string($url) ? $url : $url->getAbsoluteUrl();
    }

    /**
     * @return array{label: string, url: string, icon?: string}
     */
    public function jsonSerialize(): array
    {
        return ['label' => $this->label, 'url' => $this->url, ...($this->icon === null ? [] : ['icon' => $this->icon])];
    }
}
