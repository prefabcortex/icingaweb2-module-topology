<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Icingadb\Common\Database as IcingaDb;
use Icinga\Module\Topology\Common\Database;
use Icinga\Module\Topology\Common\Objects;
use Icinga\Module\Topology\Extension\IcingaReadings;
use Icinga\Module\Topology\Model\Element;
use Icinga\Module\Topology\Model\Plan;
use ipl\Stdlib\Filter;
use ipl\Web\Url;

/**
 * The plans in the database
 */
final class StoredPlans implements Plans
{
    use IcingaDb;

    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        return array_map(fn(Plan $plan): string => $plan->name, Plan::all(Database::get()));
    }

    /**
     * @return array<int, array{critical: int, warning: int}>
     */
    public function problems(): array
    {
        $objects = new Objects($this->getDb());

        return (new Problems(Database::get(), $objects, new IcingaReadings($objects)))->count();
    }

    public function planOf(int $element): ?int
    {
        return Element::on(Database::get())->filter(Filter::equal('id', $element))->first()?->plan_id;
    }

    public function url(int $plan): Url
    {
        return Url::fromPath('topology', ['plan' => $plan]);
    }
}
