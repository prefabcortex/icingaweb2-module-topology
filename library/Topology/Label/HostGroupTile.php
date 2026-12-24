<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Label;

use Icinga\Module\Topology\Tests\Label\HostGroupTileTest;

/**
 * What the user set for a host group in a plan. Stored as the settings of its element.
 *
 * @see HostGroupTileTest
 */
final readonly class HostGroupTile
{
    /** How many hosts that are down a tile can list */
    public const LISTS = [0, 3, 5, 10];

    /**
     * @param ?string $group The name of the host group in Icinga
     * @param int $list How many of its hosts that are down it lists, one of {@see LISTS}
     * @param bool $services Whether it shows the problems of the services too, and takes them for its state
     */
    public function __construct(public ?string $group = null, public int $list = 3, public bool $services = true)
    {
    }

    /**
     * A tile from what is stored or what its fields hold. What does not fit is left out, so it is always shown.
     *
     * @param array<string, mixed> $values
     */
    public static function from(array $values): self
    {
        $group = is_string($values['group'] ?? null) ? trim($values['group']) : '';
        $list = is_numeric($values['list'] ?? null) ? (int) $values['list'] : 3;

        return new self(
            $group === '' ? null : $group,
            in_array($list, self::LISTS, true) ? $list : 3,
            ! in_array($values['services'] ?? null, [false, 'n', '0', 0], true)
        );
    }

    /**
     * Only what is not the default
     *
     * @return array{group?: string, list?: int, services?: false}
     */
    public function toArray(): array
    {
        return [
            ...($this->group === null ? [] : ['group' => $this->group]),
            ...($this->list === 3 ? [] : ['list' => $this->list]),
            ...($this->services ? [] : ['services' => false])
        ];
    }
}
