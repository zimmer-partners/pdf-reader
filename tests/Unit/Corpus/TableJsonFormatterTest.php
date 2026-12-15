<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\TableJsonFormatter;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

/**
 * Rows from table 2-1 of the report of the Finanzkommission on the budget 2027 (26.5533.01, page 7).
 */
final class TableJsonFormatterTest extends TestCase
{
    public function testWritesTheFootnoteSpansOfCellsAsMarkers(): void
    {
        $block = TextBlock::table([new TableRow([new TableCell('Abschreibungen', spans: [new InlineSpan(14, 14, InlineSpanKind::Footnote, '1')])])]);

        self::assertSame([['rows' => [['header' => false, 'cells' => ['Abschreibungen{^1}']]]]], json_decode(TableJsonFormatter::json([$block]), true));
    }

    public function testWritesTheCellTextsAndHeaderMarksOfEveryTableInOrder(): void
    {
        $blocks = [
            TextBlock::paragraph('Tabelle 2-1: Finanzielle Eckwerte'),
            TextBlock::table([
                new TableRow([new TableCell('In Mio. Franken'), new TableCell('2025 Rechnung'), new TableCell('')], true),
                new TableRow([new TableCell('Abschreibungen' . FootnoteMarker::encode(1)), new TableCell('-251.2'), new TableCell('-238.5')]),
            ]),
            TextBlock::table([new TableRow([new TableCell('Finanzaufwand'), new TableCell('-212.9')])]),
        ];

        self::assertSame(
            [
                ['rows' => [
                    ['header' => true, 'cells' => ['In Mio. Franken', '2025 Rechnung', '']],
                    ['header' => false, 'cells' => ['Abschreibungen{^1}', '-251.2', '-238.5']],
                ]],
                ['rows' => [['header' => false, 'cells' => ['Finanzaufwand', '-212.9']]]],
            ],
            json_decode(TableJsonFormatter::json($blocks), true),
        );
    }

    public function testCollapsesTheWhitespaceOfACell(): void
    {
        $blocks = [TextBlock::table([new TableRow([new TableCell("Nicht zweckgebundenes\n Betriebsergebnis")])])];

        self::assertSame(
            [['rows' => [['header' => false, 'cells' => ['Nicht zweckgebundenes Betriebsergebnis']]]]],
            json_decode(TableJsonFormatter::json($blocks), true),
        );
    }

    public function testABadByteInACellDoesNotFailTheDocument(): void
    {
        $blocks = [TextBlock::table([new TableRow([new TableCell("Abschreibungen \xB1")])])];

        self::assertSame('Abschreibungen ?', json_decode(TableJsonFormatter::json($blocks), true)[0]['rows'][0]['cells'][0]);
    }

    public function testWritesAnEmptyListForADocumentWithoutTables(): void
    {
        self::assertSame("[]\n", TableJsonFormatter::json([TextBlock::paragraph('Text')]));
    }
}
