<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use Icinga\Module\Topology\Label\Label;
use PHPUnit\Framework\TestCase;

final class LabelTest extends TestCase
{
    public function testSendsOnlyWhatItHas(): void
    {
        self::assertSame(['title' => 'web01'], (new Label('web01'))->jsonSerialize());
    }

    public function testSendsIconAndAddress(): void
    {
        self::assertSame(
            ['title' => 'web01', 'icon' => 'server', 'address' => '10.0.0.1'],
            (new Label('web01', 'server', address: '10.0.0.1'))->jsonSerialize()
        );
    }

    public function testAnEmptyAddressIsNotSent(): void
    {
        self::assertSame(['title' => 'web01'], (new Label('web01', address: ''))->jsonSerialize());
    }

    public function testTextStaysAsItIs(): void
    {
        $hostile = '<img src=x onerror=alert(1)>';

        // Nothing is escaped here: the JavaScript only ever draws it as text
        self::assertSame(['title' => $hostile, 'icon' => $hostile], (new Label($hostile, $hostile))->jsonSerialize());
        self::assertStringNotContainsString('<', (string) json_encode(new Label($hostile), JSON_HEX_TAG));
    }
}
