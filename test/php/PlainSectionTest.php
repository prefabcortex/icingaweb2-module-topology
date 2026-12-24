<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Hook;

use Icinga\Module\Topology\Hook\V1\PlainSection;
use PHPUnit\Framework\TestCase;

final class PlainSectionTest extends TestCase
{
    public function testTheFieldsThatSearchHoldWhatWasSentElseWhatIsStored(): void
    {
        $section = new PlainSection(['host' => 'web01', 'service' => 'web01!http']);
        $section->addHost('host', ['value' => 'db01']);
        $section->addService('service', ['value' => 'db01!mysql']);
        $section->addHostGroup('group', ['value' => 'databases']);

        self::assertSame(
            ['host' => 'web01', 'service' => 'web01!http', 'group' => 'databases'],
            $section->values()
        );
    }
}
