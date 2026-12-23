<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\BoxedLine;
use PdfReader\Layout\BoxedWord;
use PdfReader\Layout\PageWordBoxes;
use PdfReader\Layout\WordBoxReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WordBoxReaderTest extends TestCase
{
    private const float TOLERANCE_IN_PIXELS = 0.001;

    private WordBoxReader $reader;

    protected function setUp(): void
    {
        $this->reader = new WordBoxReader();
    }

    public function testReadsTheRecordedPageAtTheGivenIndex(): void
    {
        $pages = $this->reader->readPages($this->recordedPage(), 4);

        self::assertSame([4], array_keys($pages));
    }

    public function testKeepsTheWordsOfALineInTheirOrder(): void
    {
        $line = $this->recordedLineWith('Specific');

        self::assertSame(['See', 'Specific', 'Instructions', 'on', 'page', '3.'], $this->textsOf($line));
    }

    public function testGivesTheBoxesOfLinesAndWordsInPixels(): void
    {
        $line = $this->recordedLineWith('Specific');

        // The file says 44.511978, 154.653, 54.055858, 289.341 for the line and 242.821 to 273.341 for the word.
        $this->assertBox([66.767967, 231.9795, 81.083787, 434.0115], $line);
        $this->assertBox([66.767967, 364.2315, 81.083787, 410.0115], $line->words[1]);
    }

    public function testDecodesEntities(): void
    {
        $pages = $this->reader->readPages($this->document($this->page($this->line($this->word('R&amp;D')))), 0);

        self::assertSame(['R&D'], $this->textsOf($pages[0]->lines[0]));
    }

    public function testReadsLinesWhereverTheyStandInThePage(): void
    {
        $lines = '<flow><block>' . $this->line($this->word('first')) . '</block></flow>' . $this->line($this->word('second'));

        $pages = $this->reader->readPages($this->document($this->page($lines)), 0);

        self::assertSame([['first'], ['second']], array_map($this->textsOf(...), $pages[0]->lines));
    }

    public function testLeavesOutALineWithoutWords(): void
    {
        $pages = $this->reader->readPages($this->document($this->page($this->line('') . $this->line($this->word('text')))), 0);

        self::assertSame([['text']], array_map($this->textsOf(...), $pages[0]->lines));
    }

    public function testLeavesOutALineWithoutWordsWhateverItsBoxSays(): void
    {
        $pages = $this->reader->readPages($this->document($this->page('<line></line>' . $this->line($this->word('text')))), 0);

        self::assertSame([['text']], array_map($this->textsOf(...), $pages[0]->lines));
    }

    public function testLeavesOutAWordWithoutText(): void
    {
        // A character that XML does not allow is removed before the text is read.
        $lines = $this->line($this->word("\x01") . $this->word('text')) . $this->line($this->word("\x01") . $this->word(''));

        $pages = $this->reader->readPages($this->document($this->page($lines)), 0);

        self::assertSame([['text']], array_map($this->textsOf(...), $pages[0]->lines));
    }

    public function testKeepsAPageWithoutText(): void
    {
        self::assertEquals([7 => new PageWordBoxes([])], $this->reader->readPages($this->document($this->page('')), 7));
    }

    public function testCountsThePagesFromTheGivenIndex(): void
    {
        $xhtml = $this->document($this->page($this->line($this->word('one'))) . $this->page($this->line($this->word('two'))));

        $pages = $this->reader->readPages($xhtml, 12);

        self::assertSame([12, 13], array_keys($pages));
        self::assertSame(['two'], $this->textsOf($pages[13]->lines[0]));
    }

    public function testReadsTextWithCharactersThatXmlDoesNotAllow(): void
    {
        $pages = $this->reader->readPages($this->document($this->page($this->line($this->word("fi\x01rst")))), 0);

        self::assertSame(['first'], $this->textsOf($pages[0]->lines[0]));
    }

    #[DataProvider('unreadableTexts')]
    public function testGivesNoPageForAnUnreadableText(string $xhtml): void
    {
        self::assertSame([], $this->reader->readPages($xhtml, 0));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableTexts(): iterable
    {
        yield 'empty' => [''];
        yield 'no XML' => ['Syntax Error: Couldn\'t read xref table'];
        yield 'cut off' => ['<html><body><doc><page width="1" height="1"><flow>'];
        yield 'own entity definitions' => ['<!DOCTYPE html [<!ENTITY a "aaaa">]><html><body><doc><page width="1" height="1"><line xMin="1" yMin="1" xMax="2" yMax="2"><word xMin="1" yMin="1" xMax="2" yMax="2">&a;</word></line></page></doc></body></html>'];
    }

    #[DataProvider('linesWithAnUnreadableBox')]
    public function testLeavesOutOnlyThePageWithAnUnreadableBox(string $line): void
    {
        $xhtml = $this->document($this->page($line) . $this->page($this->line($this->word('readable'))));

        self::assertSame([1], array_keys($this->reader->readPages($xhtml, 0)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function linesWithAnUnreadableBox(): iterable
    {
        yield 'word without yMax' => ['<line xMin="1" yMin="1" xMax="2" yMax="2"><word xMin="1" yMin="1" xMax="2">text</word></line>'];
        yield 'word with a text for a number' => ['<line xMin="1" yMin="1" xMax="2" yMax="2"><word xMin="nan" yMin="1" xMax="2" yMax="2">text</word></line>'];
        yield 'line without xMin' => ['<line yMin="1" xMax="2" yMax="2"><word xMin="1" yMin="1" xMax="2" yMax="2">text</word></line>'];
    }

    public function testLeavesTheErrorHandlingOfLibxmlAsItWas(): void
    {
        $previousErrorHandling = libxml_use_internal_errors(false);

        $this->reader->readPages('<html>', 0);

        self::assertFalse(libxml_use_internal_errors($previousErrorHandling));
        self::assertSame([], libxml_get_errors());
    }

    private function recordedPage(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/word-boxes/w9-page-1.bbox.xhtml');
    }

    private function recordedLineWith(string $word): BoxedLine
    {
        foreach ($this->reader->readPages($this->recordedPage(), 0)[0]->lines as $line) {
            if (in_array($word, $this->textsOf($line), true)) {
                return $line;
            }
        }

        self::fail('No line holds the word ' . $word);
    }

    /**
     * @return list<string>
     */
    private function textsOf(BoxedLine $line): array
    {
        return array_map(static fn(BoxedWord $word): string => $word->text, $line->words);
    }

    /**
     * @param array{float, float, float, float} $expected left, top, right and bottom
     */
    private function assertBox(array $expected, BoxedLine|BoxedWord $boxed): void
    {
        self::assertEqualsWithDelta($expected, [$boxed->left, $boxed->top, $boxed->right, $boxed->bottom], self::TOLERANCE_IN_PIXELS);
    }

    private function document(string $pages): string
    {
        return '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">'
            . '<html xmlns="http://www.w3.org/1999/xhtml"><head><title></title></head><body><doc>' . $pages . '</doc></body></html>';
    }

    private function page(string $content): string
    {
        return '<page width="595.0" height="842.0">' . $content . '</page>';
    }

    private function line(string $words): string
    {
        return '<line xMin="10.0" yMin="10.0" xMax="50.0" yMax="20.0">' . $words . '</line>';
    }

    private function word(string $text): string
    {
        return '<word xMin="10.0" yMin="10.0" xMax="50.0" yMax="20.0">' . $text . '</word>';
    }
}
