<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Access;

use Icinga\Authentication\Auth;
use Icinga\Module\Topology\Tests\Access\AccessTest;
use ipl\Stdlib\Str;

/**
 * Which plans the user may see and edit. All of them, unless the roles have restrictions.
 *
 * A restriction is a list of plan names with commas between them, * stands for any text. The restrictions of all
 * roles count together.
 *
 * @see AccessTest
 */
final readonly class Access
{
    /** The permission to change plans at all, the restrictions below narrow it to some plans */
    public const EDIT_PERMISSION = 'topology/edit';

    public const VIEW_RESTRICTION = 'topology/filter/view';

    public const EDIT_RESTRICTION = 'topology/filter/edit';

    /**
     * @param bool $editor Whether the user has the permission {@see self::EDIT_PERMISSION}
     * @param list<string> $view The restrictions of the roles, none for all plans
     * @param list<string> $edit The same for editing, none for all plans the user sees
     */
    public function __construct(private bool $editor, private array $view = [], private array $edit = [])
    {
    }

    public static function ofUser(): self
    {
        $auth = Auth::getInstance();
        $user = $auth->getUser();
        if ($user === null || $user->isUnrestricted()) {
            return new self($auth->hasPermission(self::EDIT_PERMISSION));
        }

        return new self(
            $auth->hasPermission(self::EDIT_PERMISSION),
            array_values(array_filter($user->getRestrictions(self::VIEW_RESTRICTION), is_string(...))),
            array_values(array_filter($user->getRestrictions(self::EDIT_RESTRICTION), is_string(...)))
        );
    }

    public function sees(string $plan): bool
    {
        return $this->matches($this->view, $plan);
    }

    public function edits(string $plan): bool
    {
        return $this->editor && $this->sees($plan) && $this->matches($this->edit, $plan);
    }

    /**
     * @param list<string> $restrictions
     */
    private function matches(array $restrictions, string $plan): bool
    {
        $names = array_filter(
            array_merge(...array_map(fn(string $names): array => Str::trimSplit($names), $restrictions)),
            fn(string $name): bool => $name !== ''
        );
        foreach ($names as $name) {
            $pattern = str_replace('\*', '.*', preg_quote($name, '/'));
            if (preg_match("/^$pattern$/s", $plan) === 1) {
                return true;
            }
        }

        return $names === [];
    }
}
