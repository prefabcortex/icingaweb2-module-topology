<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Extension;

use Icinga\Module\Topology\Access\Access;
use Icinga\Module\Topology\Extension\Picture;
use ipl\Sql\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PictureTest extends TestCase
{
    /** A PNG with 3 x 2 pixels */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAMAAAACCAIAAAASFvFNAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNg'
        . 'wAQAABQAAWX1h1kAAAAASUVORK5CYII=';

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" %s><script>alert(1)</script></svg>';

    /**
     * @return array<string, array{string, array{int, int}}>
     */
    public static function sizes(): array
    {
        return [
            'of the view box'  => ['viewBox="0 0 1200 799.5"', [1200, 800]],
            'with commas'      => ['viewBox="-10,-10, 40,30"', [40, 30]],
            'not of the page'  => ['width="100%" height="100%" viewBox="0 0 400 300"', [400, 300]],
            'without view box' => ['width="640px" height="480"', [640, 480]]
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function others(): array
    {
        return [
            'nothing'              => [''],
            'text'                 => ['<b>no picture'],
            'a page'               => ['<html xmlns="http://www.w3.org/1999/xhtml"><svg/></html>'],
            'a GIF'                => ["GIF89a\x01\x00\x01\x00\x00\x00\x00;"],
            'an SVG without size'  => [sprintf(self::SVG, '')],
            'one with a wide side' => [sprintf(self::SVG, 'viewBox="0 0 20000 10"')],
            'a big file'           => [sprintf(self::SVG, 'viewBox="0 0 9 9"') . str_repeat(' ', Picture::MAX_SIZE)]
        ];
    }

    public function testReadsWhatAPictureIsFromItsContent(): void
    {
        $content = base64_decode(self::PNG, true);
        $picture = Picture::read($content);

        self::assertSame('image/png', $picture?->type);
        self::assertSame(['id' => hash('sha256', $content), 'width' => 3, 'height' => 2], $picture->stored());
    }

    /**
     * @param array{int, int} $size
     */
    #[DataProvider('sizes')]
    public function testAnSvgGetsItsSizeInPixels(string $attributes, array $size): void
    {
        $picture = Picture::read(sprintf(self::SVG, $attributes));

        self::assertSame('image/svg+xml', $picture?->type);
        self::assertSame($size, [$picture->width, $picture->height]);
        self::assertStringContainsString(sprintf('width="%d" height="%d"', ...$size), $picture->content);
    }

    #[DataProvider('others')]
    public function testTakesNothingElse(string $content): void
    {
        self::assertNotInstanceOf(Picture::class, Picture::read($content));
    }

    public function testOnlyWhoSeesAPlanWithThePictureGetsIt(): void
    {
        $db = self::createStub(Connection::class);
        $db->method('fetchPairs')->willReturn([1 => 'Internet', 2 => 'Office']);
        $db->method('fetchRow')->willReturn((object) ['type' => 'image/png', 'content' => self::PNG]);

        self::assertSame(
            ['type' => 'image/png', 'content' => base64_decode(self::PNG, true)],
            Picture::ofVisiblePlan($db, new Access(false, ['Office']), 'abc')
        );
        self::assertNull(Picture::ofVisiblePlan($db, new Access(false, ['Server room']), 'abc'));
    }
}
