<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Hook\V1;

/**
 * Looks up performance data and states in Icinga DB, only of what the user may see
 */
interface Readings
{
    /**
     * Fetches all of them with one query. Do this first, {@see get()} and {@see state()} of others ask one by one.
     *
     * @param string ...$names Each as "host!service" or "host!service!value"
     */
    public function load(string ...$names): void;

    /**
     * @param string $name As "host!service!value"
     *
     * @return ?Reading Null if there is no such value now, it is no number, or the user may not see the service
     */
    public function get(string $name): ?Reading;

    /**
     * @param string $service As "host!service"
     *
     * @return ?string Like "ok" or "critical", null if there is no such service or the user may not see it
     */
    public function state(string $service): ?string;

    /**
     * Fetches host groups with one query. Do this first, {@see hostGroup()} of others asks one by one.
     *
     * @param string ...$names Their names in Icinga
     */
    public function loadHostGroups(string ...$names): void;

    /**
     * @return ?GroupReading Null if there is no such host group or the user may see none of its hosts
     */
    public function hostGroup(string $name): ?GroupReading;

    /**
     * Fetches service groups with one query, see {@see loadHostGroups()}
     */
    public function loadServiceGroups(string ...$names): void;

    /**
     * @return ?GroupReading Null if there is no such service group or the user may see none of its services
     */
    public function serviceGroup(string $name): ?GroupReading;

    /**
     * The hosts of a host group, the worst first. One query each time.
     *
     * @param bool $problems Only those with a problem
     * @param int $limit How many at most, up to 100
     *
     * @return list<HostReading>
     */
    public function hosts(string $group, bool $problems = false, int $limit = 10): array;
}
