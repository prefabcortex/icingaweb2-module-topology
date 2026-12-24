<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Plan;

use Icinga\Module\Topology\Plan\Value;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValueTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function invalid(): iterable
    {
        yield 'no service' => ['db01'];
        yield 'empty host' => ['!mysql'];
        yield 'empty service' => ['db01!'];
        yield 'empty label' => ['db01!mysql!'];
    }

    public function testReadsAllValuesOfAService(): void
    {
        $value = Value::parse('db01!mysql');

        self::assertEquals(new Value('db01', 'mysql'), $value);
        self::assertSame('db01!mysql', (string) $value);
        self::assertTrue($value?->shows('connections'));
    }

    public function testReadsOneValue(): void
    {
        $value = Value::parse('db01!mysql!connections');

        self::assertInstanceOf(Value::class, $value);
        self::assertEquals(new Value('db01', 'mysql', 'connections'), $value);
        self::assertSame('db01!mysql', $value->service());
        self::assertTrue($value->shows('connections'));
        self::assertFalse($value->shows('uptime'));
    }

    public function testKeepsAllAfterTheSecondSeparatorAsLabel(): void
    {
        self::assertSame('C:\\ used!%', Value::parse('win01!disk!C:\\ used!%')?->label);
    }

    #[DataProvider('invalid')]
    public function testRejectsWhatIsNoValue(string $text): void
    {
        self::assertNull(Value::parse($text));
    }
}
