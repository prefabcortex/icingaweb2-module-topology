<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Label;

use Icinga\Module\Topology\Label\Above;
use Icinga\Module\Topology\Label\Metric;
use PHPUnit\Framework\TestCase;

final class AboveTest extends TestCase
{
    public function testKeepsItsLinesWithNothingToShow(): void
    {
        self::assertSame(['lines' => 2], (new Above(2))->jsonSerialize());
    }

    public function testSendsItsRows(): void
    {
        $row = Metric::format('load5', 0.3, null, null);
        self::assertInstanceOf(Metric::class, $row);

        self::assertSame(['lines' => 1, 'rows' => [$row]], (new Above(1, [$row]))->jsonSerialize());
    }
}
