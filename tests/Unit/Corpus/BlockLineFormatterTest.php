<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\BlockLineFormatter;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class BlockLineFormatterTest extends TestCase
{
    public function testWritesTheKindAndTheDetailsOfEveryBlock(): void
    {
        $table = TextBlock::table([new TableRow([new TableCell('a'), new TableCell('b')]), new TableRow([new TableCell('c'), new TableCell('d')])]);

        self::assertSame('[H2] 2.1 Titel', BlockLineFormatter::line(TextBlock::heading('2.1 Titel', 2, 'section-2-1')));
        self::assertSame('[PARAGRAPH] Ein Satz.', BlockLineFormatter::line(TextBlock::paragraph('Ein Satz.')));
        self::assertSame('[LI1 1.] Frage?', BlockLineFormatter::line(TextBlock::listItem('1.', 1, 'Frage?')));
        self::assertSame('[FN 2] Quelle', BlockLineFormatter::line(TextBlock::footnote(5, '2', 'Quelle')));
        self::assertSame('[TABLE 2x2] a b c d', BlockLineFormatter::line($table));
        self::assertSame('[FIGURE-HINT p5 n2]', BlockLineFormatter::line(TextBlock::figureHint(5, 2)));
        self::assertSame('[GRAPHIC-HINT p6 n1]', BlockLineFormatter::line(TextBlock::graphicHint(6, 1)));
        self::assertSame('[TABLE-OF-CONTENTS] Inhalt', BlockLineFormatter::line(TextBlock::tableOfContents('Inhalt', [])));
    }

    public function testMarksQuotedBlocks(): void
    {
        self::assertSame('[Q PARAGRAPH] «Zitat»', BlockLineFormatter::line(TextBlock::paragraph('«Zitat»')->asQuote()));
        self::assertSame('[Q LI1 •] Punkt', BlockLineFormatter::line(TextBlock::listItem('•', 1, 'Punkt')->asQuote()));
    }

    public function testWritesFootnoteMarkersReadablyAndKeepsTheLineOnOneLine(): void
    {
        $block = TextBlock::paragraph("Text" . FootnoteMarker::encode(3) . " weiter\n  und   mehr");

        self::assertSame('[PARAGRAPH] Text{^3} weiter und mehr', BlockLineFormatter::line($block));
    }

    public function testWritesTheFootnoteSpansAsMarkers(): void
    {
        $block = TextBlock::paragraph('Ein Satz weiter', [new InlineSpan(8, 8, InlineSpanKind::Footnote, '12')]);
        $table = TextBlock::table([new TableRow([new TableCell('Zelle eins', spans: [new InlineSpan(5, 5, InlineSpanKind::Footnote, '3')]), new TableCell('b')])]);

        self::assertSame('[PARAGRAPH] Ein Satz{^12} weiter', BlockLineFormatter::line($block));
        self::assertSame('[TABLE 1x2] Zelle{^3} eins b', BlockLineFormatter::line($table));
    }

    public function testWritesTheTitleLine(): void
    {
        self::assertSame('TITLE: Anzug betreffend Velo', BlockLineFormatter::titleLine('Anzug betreffend Velo'));
        self::assertSame('TITLE: (none)', BlockLineFormatter::titleLine(null));
    }
}
