<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * The footnotes at the foot of real pages, from the layout through the standard profile: the text frame decides where the
 * footnote area is, the size decides which lines in it are footnotes.
 */
final class FootnoteExtractorRealPagesTest extends TestCase
{
    public function testAFootnoteBlockOfAThirdOfThePageHeightIsFoundWhichTheOldBandOfThirtyPercentMissed(): void
    {
        // gr-26.0720.01, page 25: a table with notes under it, the first note at 61 % of the page height. Page 26: the amount
        // "2 838 980" at the start of a line of note 4 is no note 2.
        $footnotes = $this->footnotesOf('gr-26.0720.01-bvb-gb-p23-p27');

        self::assertCount(4, $footnotes);
        self::assertStringContainsString('über CHF 2 838 980 (Vorjahr', $footnotes[3]->text);
        self::assertStringStartsWith('Im Rahmen der Umstellung auf Swiss-GAAP-FER', $footnotes[0]->text);
        self::assertStringStartsWith('Stammhaus (Departemente und Dienststellen)', $footnotes[1]->text);
        self::assertSame([1, 2, 3, 4], array_map(static fn(TextBlock $block): ?int => $block->number, $footnotes));
    }

    public function testTheNumberedParagraphsOfTheCellsOfASynopsisAreNoFootnotes(): void
    {
        // gr-23.5237.03, page 12: below the body text two columns of numbered paragraphs, each row "1 Der Kanton ... 1 Der Kanton ...".
        self::assertSame([], $this->footnotesOf('gr-23.5237.03-synopse-p10-p17'));
    }

    public function testAFootnoteLineSplitAtAFontChangeIsNoRowOfTableCells(): void
    {
        // bl-afp-2027-2030, page 124: footnote 16 runs over two lines that split at a link and at an italic title, so both look like two columns.
        $footnotes = $this->footnotesOf('bl-afp-2027-2030-p123-p126');

        self::assertNotEmpty(array_filter($footnotes, static fn(TextBlock $block): bool => str_starts_with($block->text, 'Staatssekretariat für Wirtschaft SECO')));
    }

    public function testTheFootnoteWithASuperscriptInsideItsLineIsFoundAtTheFoot(): void
    {
        $footnotes = $this->footnotesOf('gr-24.1692.01-p6-p10');

        self::assertCount(1, $footnotes);
        self::assertStringStartsWith('Vgl. Hangartner/Kley/Brau', $footnotes[0]->text);
        self::assertSame(1, $footnotes[0]->number);
    }

    public function testTheFootnoteBelowTheLastTextOfALetterPageIsFound(): void
    {
        $footnotes = $this->footnotesOf('gr-26.0720.01-bvb-gb-p34-p38');

        self::assertCount(1, $footnotes);
        self::assertStringStartsWith('Netto-Null-Ziel bei den S', $footnotes[0]->text);
    }

    public function testTheFootnoteOfAnInterpellationAnswerIsFound(): void
    {
        $footnotes = $this->footnotesOf('gr-26.5287.02-p1-p6');

        self::assertCount(1, $footnotes);
        self::assertStringStartsWith('Ebenfalls dort finden sic', $footnotes[0]->text);
    }

    public function testAFootnoteWhoseLastLineIsOnlyANumberKeepsThatLine(): void
    {
        // 26.5151.02 page 7: footnote 9 ends "... insb. N. 7, 14 und" and the next line is "37".
        $footnotes = $this->footnotesOf('gr-26.5151.02-p4-p8');
        $texts = array_map(static fn(TextBlock $block): string => $block->text, $footnotes);
        $endingInTheNumber = array_values(array_filter($texts, static fn(string $text): bool => str_ends_with($text, 'N. 7, 14 und 37')));

        self::assertCount(1, $endingInTheNumber);
        self::assertStringContainsString('Gesichtserkennung', $endingInTheNumber[0]);
    }

    /**
     * @return list<TextBlock>
     */
    private function footnotesOf(string $fixture): array
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/frames/' . $fixture . '.xml');
        $document = DocumentStructurer::forProfile(Profile::standard())->structure(new PopplerXmlLayoutReader()->read($xml));

        return array_values(array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind->value === 'footnote'));
    }
}
