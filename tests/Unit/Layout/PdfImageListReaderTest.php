<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfImageListReader;
use PHPUnit\Framework\TestCase;

/**
 * Recorded output of `pdfimages -list` (poppler 26.10): the first 40 lines for 25.0711.01, all of 24.5111.02.
 */
final class PdfImageListReaderTest extends TestCase
{
    public function testReadsEveryImageOfTheRecordedRatschlag(): void
    {
        $images = (new PdfImageListReader())->read($this->fixture('ratschlag-25.0711.01-list.txt'));

        self::assertCount(38, $images, 'every line below the two header lines');
        self::assertEquals(new PdfImage(15, 269, 109, 166, 165, 42), $images[0], 'the first signature');
        self::assertEquals(new PdfImage(17, 600, 400, 172, 173, 65), $images[4], 'the first figure of page 17');
        self::assertEquals(new PdfImage(17, 300, 150, 91, 1599, 60, isSoftMask: true), $images[10]);
        self::assertSame([156, 156, 156, 156], array_values(array_map(
            static fn(PdfImage $image): int => $image->objectId,
            array_filter($images, static fn(PdfImage $image): bool => $image->widthPixels === 2171),
        )), 'the letterhead logo is one object on four pages');
    }

    public function testReadsTheSignaturesOfTheAnfrage(): void
    {
        $images = (new PdfImageListReader())->read($this->fixture('anfrage-24.5111.02-list.txt'));

        self::assertEquals([new PdfImage(3, 269, 109, 166, 166, 150), new PdfImage(3, 606, 128, 219, 219, 151)], $images);
    }

    public function testADocumentWithoutImagesHasNone(): void
    {
        $list = "page   num  type   width height color comp bpc  enc interp  object ID x-ppi y-ppi size ratio\n"
            . "--------------------------------------------------------------------------------------------\n";

        self::assertSame([], (new PdfImageListReader())->read($list));
    }

    public function testSkipsLinesOfAnotherShape(): void
    {
        $list = "  17     4 image     600   400  rgb     3   8  image  no        65  0   172   173  554K  79%\n"
            . "Syntax Error: something went wrong\n"
            . "  17     5 image     600   abc  rgb     3   8  image  no        57  0   172   172 67.9K  13%\n"
            . "   0     6 image     600   300  rgb     3   8  image  no        58  0   172   171 68.0K  13%\n"
            . "  17     7 image     600   300  rgb     3   8  image  no   [inline]      172   171 68.0K  13%\n";

        self::assertEquals([new PdfImage(17, 600, 400, 172, 173, 65)], (new PdfImageListReader())->read($list));
    }

    public function testAResolutionUnderOnePixelPerInchIsUnknown(): void
    {
        $list = "   1     0 image    2239     1  rgb     3   8  image  no         6  0   300 0.385   12B 0.2%\n"
            . "   1     1 image       1  2239  rgb     3   8  image  no         7  0 0.385   300   12B 0.2%\n";

        self::assertEquals([new PdfImage(1, 2239, 1, 300, 0, 6), new PdfImage(1, 1, 2239, 0, 300, 7)], (new PdfImageListReader())->read($list));
    }

    public function testOnlyAResolutionMayBeAFraction(): void
    {
        $list = " 1.5     0 image    2239     1  rgb     3   8  image  no         6  0   300   300   12B 0.2%\n"
            . "   1     1 image  2239.5     1  rgb     3   8  image  no         6  0   300   300   12B 0.2%\n"
            . "   1     2 image    2239   1.5  rgb     3   8  image  no         6  0   300   300   12B 0.2%\n"
            . "   1     3 image    2239     1  rgb     3   8  image  no       6.5  0   300   300   12B 0.2%\n"
            . "   1     4 image    2239     1  rgb     3   8  image  no         6  0   300   .38   12B 0.2%\n";

        self::assertSame([], (new PdfImageListReader())->read($list));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/images/' . $name);
    }
}
