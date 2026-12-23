<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\WordBoxShortfall;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WordBoxShortfallTest extends TestCase
{
    #[DataProvider('unexpectedFaults')]
    public function testTheReasonOfAnUnexpectedFaultNamesItsClassAndNoPath(\Throwable $error, string $reason): void
    {
        self::assertSame($reason, WordBoxShortfall::reasonOfAnUnexpectedFault($error));
    }

    /**
     * @return iterable<string, array{\Throwable, string}>
     */
    public static function unexpectedFaults(): iterable
    {
        yield 'a wrong type, whose message names the calling file' => [
            new \TypeError('read(): Argument #1 ($page) must be of type int, string given, called in /srv/app/src/Reader.php on line 12'),
            'unexpected TypeError',
        ];
        // The name of an anonymous class holds the path of its file.
        yield 'an anonymous class' => [new class ('broken') extends \RuntimeException {}, 'unexpected RuntimeException@anonymous'];
    }
}
