<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Plan;

use Icinga\Module\Topology\Tests\Plan\RulesTest;

/**
 * What may be done with what is marked in the edit mode. Things are given as [type, id], like ['group', 2].
 *
 * @see RulesTest
 */
final class Rules
{
    /**
     * Whether the two are connected already, in either direction
     *
     * @param list<array{array{string, int}, array{string, int}}> $connections The ends of each connection
     * @param list<array{string, int}> $ends
     */
    public static function connected(array $connections, array $ends): bool
    {
        foreach ($connections as $pair) {
            if ($pair === $ends || array_reverse($pair) === $ends) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a group is a place to move to: it is none of the moved ones and not in one of them
     *
     * @param array<int, ?int> $parents The group around each group
     * @param list<array{string, int}> $moved
     */
    public static function movable(array $parents, ?int $target, array $moved): bool
    {
        if ($target === null) {
            return true;
        }

        if (! array_key_exists($target, $parents)) {
            return false;
        }

        return ! self::inside($parents, $target, $moved);
    }

    /**
     * Whether a group is one of the given ones or in one of them
     *
     * @param array<int, ?int> $parents The group around each group
     * @param list<array{string, int}> $ids
     */
    public static function inside(array $parents, ?int $group, array $ids): bool
    {
        for (; $group !== null; $group = $parents[$group]) {
            if (in_array(['group', $group], $ids, true)) {
                return true;
            }
        }

        return false;
    }
}
