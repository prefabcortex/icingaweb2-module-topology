<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Access;

use Icinga\Module\Topology\Access\Access;
use PHPUnit\Framework\TestCase;

final class AccessTest extends TestCase
{
    public function testWithoutRestrictionsAllPlansAreSeen(): void
    {
        self::assertTrue((new Access(false))->sees('Office'));
    }

    public function testEditingNeedsThePermission(): void
    {
        self::assertFalse((new Access(false))->edits('Office'));
        self::assertTrue((new Access(true))->edits('Office'));
    }

    public function testARestrictionNamesThePlans(): void
    {
        $access = new Access(true, ['Office, Customer *']);

        self::assertTrue($access->sees('Office'));
        self::assertTrue($access->sees('Customer A'));
        self::assertFalse($access->sees('Office 2'));
        self::assertFalse($access->sees('office'));
    }

    public function testANameIsNoRegularExpression(): void
    {
        self::assertFalse((new Access(true, ['Net.']))->sees('Nets'));
        self::assertTrue((new Access(true, ['Net (old)']))->sees('Net (old)'));
    }

    public function testTheRestrictionsOfSeveralRolesAddUp(): void
    {
        $access = new Access(true, ['Office', 'Datacenter']);

        self::assertTrue($access->sees('Office'));
        self::assertTrue($access->sees('Datacenter'));
        self::assertFalse($access->sees('Customer A'));
    }

    public function testOnlyWhatIsSeenCanBeEdited(): void
    {
        $access = new Access(true, ['Office', 'Datacenter'], ['Office', 'Customer A']);

        self::assertTrue($access->edits('Office'));
        self::assertFalse($access->edits('Datacenter'));
        self::assertFalse($access->edits('Customer A'));
    }
}
