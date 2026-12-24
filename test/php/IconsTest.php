<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests;

use Icinga\Module\Topology\Common\Icons;
use PHPUnit\Framework\TestCase;

final class IconsTest extends TestCase
{
    public function testKeepsOnlySolidIconsWithTheirTerms(): void
    {
        $json = json_encode([
            'server' => ['styles' => ['solid', 'regular'], 'search' => ['terms' => ['host', 'machine']]],
            'github' => ['styles' => ['brands'], 'search' => ['terms' => ['git']]],
            'plus' => ['styles' => ['solid']],
        ]);

        self::assertSame(['server' => ['host', 'machine'], 'plus' => []], Icons::fromMetadata((string) $json));
    }

    public function testNamesOfDigitsAreIntegerKeys(): void
    {
        $json = '{"0": {"styles": ["solid"], "search": {"terms": ["zero"]}}}';

        self::assertSame([0 => ['zero']], Icons::fromMetadata($json));
    }
}
