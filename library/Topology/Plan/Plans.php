<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use ipl\Web\Url;

/**
 * The plans there are, for an element that stands for another plan
 */
interface Plans
{
    /**
     * @return array<int, string> The names of all plans by their ids
     */
    public function names(): array;

    /**
     * @return array<int, array{critical: int, warning: int}> By plan id, see {@see Problems}
     */
    public function problems(): array;

    /**
     * The plan an element is on
     */
    public function planOf(int $element): ?int;

    public function url(int $plan): Url;
}
