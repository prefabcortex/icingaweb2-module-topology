<?php

declare(strict_types=1);

namespace Icinga\Module\Topology\Tests\Common;

use GuzzleHttp\Psr7\ServerRequest;
use Icinga\Module\Topology\Common\Form;
use PHPUnit\Framework\TestCase;

final class FormTest extends TestCase
{
    public function testSaysWhenPhpDroppedWhatWasSent(): void
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        $dropped = $this->send($limit + 1, []);
        self::assertFalse($dropped->hasBeenSent());
        self::assertCount(1, $dropped->getMessages());

        foreach ([$this->send($limit, []), $this->send($limit + 1, ['name' => 'web01'])] as $form) {
            self::assertTrue($form->hasBeenSent());
            self::assertSame([], $form->getMessages());
        }
    }

    public function testTakesOnlyTheNameOfAViewAndPositionsOfASaneSize(): void
    {
        $form = new class extends Form {
            public function view(string $value): bool
            {
                return self::viewValidator()->isValid($value);
            }

            public function positions(string $value): bool
            {
                return self::positionsValidator()->isValid($value);
            }
        };

        self::assertTrue($form->view('right'));
        self::assertTrue($form->view('down:group:3:group:12'));
        self::assertFalse($form->view('right:group:x'));
        self::assertFalse($form->view(str_repeat('a', 300)));

        self::assertTrue($form->positions('{"element:1":{"x":1,"y":2}}'));
        self::assertFalse($form->positions('no json'));
        self::assertFalse($form->positions('[' . str_repeat('1,', 500_000) . '1]'));
    }

    /**
     * @param array<string, string> $body What PHP made of it
     */
    private function send(int $length, array $body): Form
    {
        $request = new ServerRequest('POST', '/', [], null, '1.1', ['CONTENT_LENGTH' => (string) $length]);

        return (new class extends Form {
        })->handleRequest($request->withParsedBody($body));
    }
}
