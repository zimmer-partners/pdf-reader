<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\NarrowFragments;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\WordBoxScan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NarrowFragmentsTest extends TestCase
{
    /** The measures of the name of an icon in awesome-coverletter, page 1: a width, but one far too small. */
    private const string PAGE_WITH_THE_NAME_OF_A_GLYPH = '<pdf2xml><page number="1" position="absolute" top="0" left="0" height="1262" width="893">'
        . '<fontspec id="0" size="20" family="FontAwesome" color="#000000"/>'
        . '<text top="107" left="300" width="9" height="20" font="0">GITHUB-SQUARE</text></page></pdf2xml>';

    /** The recorder records the pages with a narrow fragment: a page asked for beyond them would never have its boxes. */
    #[DataProvider('layoutsWithAPageThatNeedsWordBoxes')]
    public function testHoldsEveryPageThatTheLayoutReaderAsksFor(string $layoutXml): void
    {
        $askedPages = [];
        new PopplerXmlLayoutReader()->read($layoutXml, null, static function (array $pageIndexes) use (&$askedPages): WordBoxScan {
            $askedPages = $pageIndexes;

            return new WordBoxScan([], []);
        });
        $pagesWithNarrowFragments = array_keys(array_filter(
            NarrowFragments::readPages($layoutXml),
            static fn(PageFragments $page): bool => $page->fragments !== [],
        ));

        self::assertNotSame([], $askedPages);
        self::assertSame([], array_diff($askedPages, $pagesWithNarrowFragments));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function layoutsWithAPageThatNeedsWordBoxes(): iterable
    {
        foreach (glob(__DIR__ . '/../../fixtures/word-boxes/*.xml') ?: [] as $file) {
            yield basename($file, '.xml') => [(string) file_get_contents($file)];
        }

        yield 'the name of a glyph' => [self::PAGE_WITH_THE_NAME_OF_A_GLYPH];
    }
}
