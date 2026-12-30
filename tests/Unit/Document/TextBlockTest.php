<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\BlockKind;
use InvalidArgumentException;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\CellValue;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextBlockTest extends TestCase
{
    public function testAHeadingKeepsItsLevelAndAnchorInTheRoundTrip(): void
    {
        $block = TextBlock::heading('2.1 Ausgangslage', 2, 'section-2-1');

        $restored = TextBlock::fromArray($block->toArray());

        self::assertEquals($block, $restored);
        self::assertSame(2, $restored?->level);
        self::assertSame('section-2-1', $restored?->anchor);
    }

    public function testATableOfContentsKeepsItsEntriesInTheRoundTrip(): void
    {
        $block = TextBlock::tableOfContents('Inhalt', [
            new TocEntry('1. Begehren', 1, 'section-1'),
            new TocEntry('7. Prüfungen', 1, null),
        ]);

        $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertEquals($block, $restored);
        self::assertSame(BlockKind::TableOfContents, $restored?->kind);
        self::assertNull($restored?->entries[1]->anchor);
    }

    public function testAParagraphStaysAsSimpleAsBefore(): void
    {
        self::assertSame(['kind' => 'paragraph', 'text' => 'Ein Satz.', 'spans' => []], TextBlock::paragraph('Ein Satz.')->toArray());
    }

    public function testAQuotedBlockKeepsTheMarkInTheRoundTrip(): void
    {
        foreach ([TextBlock::paragraph('«Ein Zitat.»'), TextBlock::listItem('1.', 1, 'Eine zitierte Frage?'), TextBlock::table([new TableRow([new TableCell('Departement')])])] as $unquoted) {
            $block = $unquoted->asQuote();
            $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

            self::assertTrue($block->quoted);
            self::assertEquals($block, $restored);
            self::assertTrue($block->toArray()['quoted']);
        }
    }

    public function testOnlyParagraphsListItemsAndTablesCanBeQuoted(): void
    {
        self::assertFalse(TextBlock::heading('Titel', 1, null)->asQuote()->quoted);
        self::assertFalse(TextBlock::fromArray(['kind' => 'heading', 'text' => 'Titel', 'level' => 1, 'anchor' => null, 'spans' => [], 'quoted' => true])?->quoted);
        self::assertFalse(TextBlock::fromArray(['kind' => 'paragraph', 'text' => 'Text', 'spans' => [], 'quoted' => 'ja'])?->quoted);
    }

    public function testTheConstructorKeepsWorkingForPlainBlocks(): void
    {
        $heading = new TextBlock(BlockKind::Heading, 'Begründung');

        self::assertSame(1, $heading->level);
        self::assertNull($heading->anchor);
    }

    public function testRefusesDamagedTableOfContentsEntries(): void
    {
        self::assertNull(TextBlock::fromArray(['kind' => 'table-of-contents', 'text' => 'Inhalt', 'entries' => [['title' => 5]]]));
    }

    public function testAListItemKeepsItsMarkerAndLevelInTheRoundTrip(): void
    {
        $block = TextBlock::listItem('a)', 2, 'Ein Unterpunkt');

        $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertEquals($block, $restored);
        self::assertSame(['kind' => 'list-item', 'text' => 'Ein Unterpunkt', 'marker' => 'a)', 'level' => 2, 'spans' => []], $block->toArray());
    }

    public function testAListItemLevelStaysBetweenOneAndFour(): void
    {
        self::assertSame(4, TextBlock::listItem('•', 7, 'Tief')->level);
        self::assertSame(1, TextBlock::listItem('•', 0, 'Flach')->level);
    }

    public function testAFootnoteKeepsItsNumberAndPrintedNumberInTheRoundTrip(): void
    {
        $block = TextBlock::footnote(2, '1', 'Marti, M. (2020): Understanding earthquake communication.');

        $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertEquals($block, $restored);
        self::assertSame(2, $restored?->number);
        self::assertSame('1', $restored?->marker);
    }

    public function testRefusesDamagedListItemsAndFootnotes(): void
    {
        self::assertNull(TextBlock::fromArray(['kind' => 'list-item', 'text' => 'x', 'level' => 1]));
        self::assertNull(TextBlock::fromArray(['kind' => 'footnote', 'text' => 'x', 'number' => '1', 'marker' => '1']));
        self::assertNull(TextBlock::fromArray(['kind' => 'footnote', 'text' => 'x', 'number' => 0, 'marker' => '1']));
        self::assertNull(TextBlock::fromArray(['kind' => 'footnote', 'text' => 'x', 'number' => -3, 'marker' => '1']));
    }

    public function testATableKeepsItsRowsAndCellsInTheRoundTrip(): void
    {
        $block = TextBlock::table([
            new TableRow([new TableCell('Investitionskosten', bold: true), new TableCell('In Franken', CellAlignment::Right, bold: true)], header: true),
            new TableRow([new TableCell('Übergeordnete Leistungen', indent: 1), new TableCell('302’000', CellAlignment::Right)]),
            new TableRow([new TableCell('Zwischentotal I', italic: true), new TableCell('3’743’000', CellAlignment::Right, italic: true)]),
        ]);

        $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertEquals($block, $restored);
        self::assertSame(BlockKind::Table, $restored?->kind);
        self::assertTrue($restored->rows[0]->header);
        self::assertSame(1, $restored->rows[1]->cells[0]->indent);
        self::assertSame(CellAlignment::Right, $restored->rows[1]->cells[1]->alignment);
        self::assertTrue($restored->rows[2]->cells[1]->italic);
    }

    public function testATableKeepsRowHeaderColumnAndColumnKindsInTheRoundTrip(): void
    {
        $block = new TextBlock(BlockKind::Table, '', rows: [
            new TableRow([new TableCell('Text'), new TableCell('Betrag')], header: true),
            new TableRow([new TableCell('Ertrag'), new TableCell('5 %', CellAlignment::Right, value: new CellValue(5, '%'))]),
        ], rowHeaderColumn: 0, columnKinds: [ColumnKind::Text, ColumnKind::Amount]);

        $data = json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(0, $data['rowHeaderColumn']);
        self::assertSame(['text', 'amount'], $data['columnKinds']);
        self::assertEquals($block, TextBlock::fromArray($data));
    }

    public function testATableWithoutSemanticsWritesNoSuchKeys(): void
    {
        $data = TextBlock::table([new TableRow([new TableCell('x')])])->toArray();

        self::assertArrayNotHasKey('rowHeaderColumn', $data);
        self::assertArrayNotHasKey('columnKinds', $data);
    }

    public function testTwoLeadingHeaderRowsRoundTrip(): void
    {
        $block = TextBlock::table([
            new TableRow([new TableCell('A'), new TableCell('')], header: true),
            new TableRow([new TableCell('B'), new TableCell('C')], header: true),
            new TableRow([new TableCell('1'), new TableCell('2')]),
        ]);

        self::assertEquals($block, TextBlock::fromArray($block->toArray()));
    }

    public function testACellKeepsColspanAndValueInTheRoundTrip(): void
    {
        $block = TextBlock::table([new TableRow([new TableCell('5 %', colspan: 2, value: new CellValue(5, '%')), new TableCell('')], header: true)]);

        $restored = TextBlock::fromArray($block->toArray());

        self::assertEquals($block, $restored);
        self::assertSame(2, $restored?->rows[0]->cells[0]->colspan);
    }

    public function testRefusesDamagedSemantics(): void
    {
        $row = new TableRow([new TableCell('a'), new TableCell('b')]);

        foreach ([
            static fn() => new TextBlock(BlockKind::Table, '', rows: [$row], columnKinds: [ColumnKind::Text]),
            static fn() => new TextBlock(BlockKind::Table, '', rows: [$row], rowHeaderColumn: 2),
            static fn() => new TextBlock(BlockKind::Paragraph, 'x', rowHeaderColumn: 0),
            static fn() => new TextBlock(BlockKind::Paragraph, 'x', columnKinds: [ColumnKind::Text]),
            static fn() => new TableCell('x', colspan: 0),
        ] as $build) {
            try {
                $build();
                self::fail('An InvalidArgumentException was expected.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }

        $data = TextBlock::table([$row])->toArray();
        self::assertNull(TextBlock::fromArray([...$data, 'columnKinds' => ['text']]));
        self::assertNull(TextBlock::fromArray([...$data, 'columnKinds' => ['nonsense', 'text']]));
        self::assertNull(TextBlock::fromArray([...$data, 'rowHeaderColumn' => 2]));
        self::assertNull(TextBlock::fromArray([...$data, 'rowHeaderColumn' => '0']));
    }

    public function testATableHasNoTextOfItsOwnButItsCellsAreReadable(): void
    {
        $block = TextBlock::table([
            new TableRow([new TableCell('Phasen'), new TableCell('von')]),
            new TableRow([new TableCell('Entwurfsplanung'), new TableCell('')]),
        ]);

        self::assertSame('', $block->text);
        self::assertSame('Phasen von Entwurfsplanung ', $block->readableText());
        self::assertSame('Ein Satz.', TextBlock::paragraph('Ein Satz.')->readableText());
    }

    public function testAFigureHintKeepsItsPageAndCountInTheRoundTrip(): void
    {
        $block = TextBlock::figureHint(17, 2);

        $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertEquals($block, $restored);
        self::assertSame(['kind' => 'figure-hint', 'text' => '', 'count' => 2, 'pdfPage' => 17], $block->toArray());
    }

    public function testAGraphicHintKeepsItsPageAndCountInTheRoundTrip(): void
    {
        $block = TextBlock::graphicHint(11, 2);

        $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertEquals($block, $restored);
        self::assertSame(['kind' => 'graphic-hint', 'text' => '', 'count' => 2, 'pdfPage' => 11], $block->toArray());
        self::assertSame('', $block->readableText(), 'a graphic has no text of its own');
    }

    public function testAGraphicHintNamesAtLeastOneGraphicOnAPageFromOne(): void
    {
        self::assertEquals(TextBlock::graphicHint(1, 1), TextBlock::graphicHint(0, 0));
    }

    public function testACellIndentStaysBetweenZeroAndThree(): void
    {
        self::assertSame(3, (new TableCell('Tief', indent: 7))->indent);
        self::assertSame(0, (new TableCell('Flach', indent: -1))->indent);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('damagedTablesAndFigureHints')]
    public function testRefusesDamagedTablesAndFigureHints(array $data): void
    {
        self::assertNull(TextBlock::fromArray($data));
    }

    /** @return array<string, array{array<mixed>}> */
    public static function damagedTablesAndFigureHints(): array
    {
        $cell = ['text' => 'x', 'alignment' => 'left', 'bold' => false, 'italic' => false, 'indent' => 0];

        return [
            'table without rows' => [['kind' => 'table', 'text' => '']],
            'table with an empty list of rows' => [['kind' => 'table', 'text' => '', 'rows' => []]],
            'row without cells' => [['kind' => 'table', 'text' => '', 'rows' => [['header' => false, 'cells' => []]]]],
            'row that is no list' => [['kind' => 'table', 'text' => '', 'rows' => ['row']]],
            'rows of different width' => [['kind' => 'table', 'text' => '', 'rows' => [['header' => false, 'cells' => [$cell, $cell]], ['header' => false, 'cells' => [$cell]]]]],
            'unknown alignment' => [['kind' => 'table', 'text' => '', 'rows' => [['header' => false, 'cells' => [array_merge($cell, ['alignment' => 'center'])]]]]],
            'indent as text' => [['kind' => 'table', 'text' => '', 'rows' => [['header' => false, 'cells' => [array_merge($cell, ['indent' => '1'])]]]]],
            'header flag missing' => [['kind' => 'table', 'text' => '', 'rows' => [['cells' => [$cell]]]]],
            'header row below the first row' => [['kind' => 'table', 'text' => '', 'rows' => [['header' => false, 'cells' => [$cell]], ['header' => true, 'cells' => [$cell]]]]],
            'header row below a body row after a header row' => [['kind' => 'table', 'text' => '', 'rows' => [['header' => true, 'cells' => [$cell]], ['header' => false, 'cells' => [$cell]], ['header' => true, 'cells' => [$cell]]]]],
            'rows with keys' => [['kind' => 'table', 'text' => '', 'rows' => ['first' => ['header' => false, 'cells' => [$cell]]]]],
            'cells with keys' => [['kind' => 'table', 'text' => '', 'rows' => [['header' => false, 'cells' => ['first' => $cell]]]]],
            'figure hint without page' => [['kind' => 'figure-hint', 'text' => '', 'count' => 1]],
            'figure hint on page 0' => [['kind' => 'figure-hint', 'text' => '', 'pdfPage' => 0, 'count' => 1]],
            'figure hint without figures' => [['kind' => 'figure-hint', 'text' => '', 'pdfPage' => 3, 'count' => 0]],
            'figure count as text' => [['kind' => 'figure-hint', 'text' => '', 'pdfPage' => 3, 'count' => '2']],
            'graphic hint without page' => [['kind' => 'graphic-hint', 'text' => '', 'count' => 1]],
            'graphic hint on page 0' => [['kind' => 'graphic-hint', 'text' => '', 'pdfPage' => 0, 'count' => 1]],
            'graphic hint without graphics' => [['kind' => 'graphic-hint', 'text' => '', 'pdfPage' => 11, 'count' => 0]],
            'graphic count as text' => [['kind' => 'graphic-hint', 'text' => '', 'pdfPage' => 11, 'count' => '1']],
        ];
    }

    public function testNoBlockKeepsSymbolFontCharacters(): void
    {
        self::assertSame('Machbarkeitsstudie 2023 Anforderungen', TextBlock::paragraph("Machbarkeitsstudie 2023 \u{F02D} Anforderungen")->text);
        self::assertSame('Erdbebensimulator', TextBlock::heading("\u{F0E0} Erdbebensimulator", 2, 'section-x')->text);
        self::assertSame('Ein Punkt', TextBlock::listItem('•', 1, "Ein \u{F0B7} Punkt")->text);
        self::assertSame("Quelle \u{E000}1\u{E001}", TextBlock::footnote(1, '1', "Quelle \u{F0A7}\u{E000}1\u{E001}")->text);
        self::assertSame('Inhalt', TextBlock::tableOfContents("Inhalt \u{F076}", [])->text);
        self::assertSame('Hardware', (new TableCell("\u{F0B7} Hardware"))->text);
    }

    public function testACachedBlockLosesItsSymbolFontCharacters(): void
    {
        self::assertSame('Ein Satz', TextBlock::fromArray(['kind' => 'paragraph', 'text' => "\u{F02D} Ein Satz", 'spans' => []])?->text);
    }

    public function testABlockKeepsItsPagesInTheRoundTrip(): void
    {
        $block = TextBlock::paragraph('Satz')->onPage(3, '12')->asQuote();

        $restored = TextBlock::fromArray(json_decode(json_encode($block->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));

        self::assertEquals($block, $restored);
        self::assertSame(3, $restored?->pdfPage);
        self::assertSame('12', $restored?->printedPage);
        self::assertSame(3, $block->toArray()['pdfPage']);
        self::assertSame('12', $block->toArray()['printedPage']);
    }

    public function testABlockWithoutPagesWritesNoPageKeys(): void
    {
        self::assertArrayNotHasKey('pdfPage', TextBlock::paragraph('Satz')->toArray());
        self::assertArrayNotHasKey('printedPage', TextBlock::paragraph('Satz')->toArray());
    }

    public function testAHintKeepsItsPageInPdfPageAndHasNoNumber(): void
    {
        $block = TextBlock::figureHint(5, 2);

        self::assertSame(5, $block->pdfPage);
        self::assertNull($block->number);
        self::assertArrayNotHasKey('number', $block->toArray());
    }

    public function testAPageBelowOneOrAnEmptyPrintedPageIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TextBlock::paragraph('x')->onPage(0, null);
    }

    public function testDamagedPagesRefuseTheBlock(): void
    {
        self::assertNull(TextBlock::fromArray(['kind' => 'paragraph', 'text' => 'x', 'spans' => [], 'pdfPage' => 0]));
        self::assertNull(TextBlock::fromArray(['kind' => 'paragraph', 'text' => 'x', 'spans' => [], 'pdfPage' => '2']));
        self::assertNull(TextBlock::fromArray(['kind' => 'paragraph', 'text' => 'x', 'spans' => [], 'printedPage' => '']));
    }

    /** @param non-empty-list<TableRow> $rows */
    #[DataProvider('provideTablesWithSpansThatFit')]
    public function testKeepsSpansThatFitInTheRoundTrip(array $rows): void
    {
        $block = TextBlock::table($rows);

        self::assertEquals($block, TextBlock::fromArray($block->toArray()));
    }

    /** @return iterable<string, array{non-empty-list<TableRow>}> */
    public static function provideTablesWithSpansThatFit(): iterable
    {
        $empty = new TableCell('');
        $text = new TableCell('x');

        yield 'a colspan in a body row' => [[new TableRow([$text, $text]), new TableRow([new TableCell('a', colspan: 2), $empty])]];
        yield 'a rowspan in the header' => [[new TableRow([new TableCell('a', rowspan: 2), $text], true), new TableRow([$empty, $text], true)]];
        yield 'a rowspan in the body, down to the last row' => [[new TableRow([$text, new TableCell('a', rowspan: 2)]), new TableRow([$text, $empty])]];
        yield 'both on one cell' => [[new TableRow([new TableCell('a', colspan: 2, rowspan: 2), $empty, $text]), new TableRow([$empty, $empty, $text])]];
        yield 'two spans side by side' => [[new TableRow([new TableCell('a', rowspan: 2), new TableCell('b', rowspan: 2)]), new TableRow([$empty, $empty])]];
    }

    /** @param non-empty-list<TableRow> $rows */
    #[DataProvider('provideTablesWithSpansThatDoNotFit')]
    public function testRefusesSpansThatDoNotFit(array $rows): void
    {
        self::assertNull(TextBlock::fromArray([
            'kind' => 'table',
            'text' => '',
            'rows' => array_map(static fn(TableRow $row): array => $row->toArray(), $rows),
        ]));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A span must stay inside the table and cover only empty cells.');

        TextBlock::table($rows);
    }

    /** @return iterable<string, array{non-empty-list<TableRow>}> */
    public static function provideTablesWithSpansThatDoNotFit(): iterable
    {
        $empty = new TableCell('');
        $text = new TableCell('x');
        $both = new TableCell('a', colspan: 2, rowspan: 2);

        yield 'past the last column' => [[new TableRow([$text, new TableCell('a', colspan: 2)], true)]];
        yield 'past the last row' => [[new TableRow([$text, $text]), new TableRow([$text, new TableCell('a', rowspan: 2)])]];
        yield 'over a text to the right' => [[new TableRow([new TableCell('a', colspan: 2), $text], true)]];
        yield 'over a text below' => [[new TableRow([new TableCell('a', rowspan: 2), $text]), new TableRow([$text, $text])]];
        yield 'over a text in the rectangle of both' => [[new TableRow([$both, $empty]), new TableRow([$empty, $text])]];
        yield 'over an empty cell with a colspan' => [[new TableRow([new TableCell('a', colspan: 2), new TableCell('', colspan: 2), $empty])]];
        yield 'over an empty cell with a rowspan' => [[new TableRow([new TableCell('a', colspan: 2), new TableCell('', rowspan: 2)]), new TableRow([$text, $empty])]];
        yield 'over a cell that another span covers' => [[new TableRow([$text, new TableCell('a', rowspan: 2)]), new TableRow([new TableCell('b', colspan: 2), $empty])]];
    }

    /** @param list<array<string, mixed>> $rows */
    #[DataProvider('provideRawRowsWithDamagedSpans')]
    public function testRawDataWithDamagedSpansGivesNullAndThrowsNothing(array $rows): void
    {
        $table = ['kind' => 'table', 'text' => '', 'rows' => $rows];

        self::assertNull(TextBlock::fromArray($table));
        self::assertNull(Document::fromArray(['schemaVersion' => Document::SCHEMA_VERSION, 'title' => null, 'blocks' => [$table]]));
    }

    /** @return iterable<string, array{list<array<string, mixed>>}> */
    public static function provideRawRowsWithDamagedSpans(): iterable
    {
        $text = (new TableCell('x'))->toArray();
        $empty = (new TableCell(''))->toArray();
        $row = static fn(array ...$cells): array => ['header' => false, 'cells' => $cells];

        yield 'a rowspan of 0' => [[$row([...$text, 'rowspan' => 0]), $row($empty)]];
        yield 'a rowspan that is a text' => [[$row([...$text, 'rowspan' => '2']), $row($empty)]];
        yield 'a rowspan into a shorter row' => [[$row($text, [...$text, 'rowspan' => 2]), $row($text)]];
        yield 'a colspan in a row longer than the first' => [[$row($text), $row([...$text, 'colspan' => 2], $empty)]];
    }

    public function testRawDataWithAValidRowspanIsRead(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('x', rowspan: 2)]), new TableRow([new TableCell('')])])]);

        self::assertEquals($document, Document::fromArray($document->toArray()));
    }

    public function testACustomBlockRoundTripsWithItsKindMetaSpansAndPages(): void
    {
        $block = TextBlock::custom('protocol-header', 'Sitzung 5', [new InlineSpan(0, 0, InlineSpanKind::Footnote, '1')], ['role' => 'motion', 'order' => 3, 'ratio' => 0.5, 'open' => true])->onPage(4, '12');

        $data = $block->toArray();
        $restored = TextBlock::fromArray($data);

        self::assertSame('custom', $data['kind']);
        self::assertSame('protocol-header', $data['customKind']);
        self::assertSame(['role' => 'motion', 'order' => 3, 'ratio' => 0.5, 'open' => true], $data['meta']);
        self::assertEquals($block, $restored);
        self::assertSame('Sitzung 5', $block->readableText());
    }

    public function testMetaIsWrittenOnlyWhenNotEmptyAndWithMetaCopies(): void
    {
        $paragraph = TextBlock::paragraph('Text');

        self::assertArrayNotHasKey('meta', $paragraph->toArray());

        $withMeta = $paragraph->withMeta(['role' => 'motion'])->onPage(2, null)->asQuote();

        self::assertSame(['role' => 'motion'], $withMeta->meta);
        self::assertTrue($withMeta->quoted);
        self::assertEquals($withMeta, TextBlock::fromArray($withMeta->toArray()));
        self::assertSame([], $paragraph->meta);
    }

    public function testACustomBlockKeepsItsKindAndMetaInEveryCopy(): void
    {
        $block = TextBlock::custom('note', 'x', meta: ['a' => 1]);

        foreach ([$block->onPage(1, '1'), $block->asQuote(), $block->withMeta(['a' => 1])] as $copy) {
            self::assertSame('note', $copy->customKind);
            self::assertSame(['a' => 1], $copy->meta);
            self::assertFalse($copy->quoted);
        }
    }

    /**
     * @param array<mixed> $meta
     */
    #[DataProvider('invalidCustomBlocks')]
    public function testAnInvalidCustomKindOrMetaIsRefused(string $customKind, array $meta): void
    {
        $this->expectException(InvalidArgumentException::class);

        TextBlock::custom($customKind, 'x', meta: $meta);
    }

    /**
     * @return iterable<string, array{string, array<mixed>}>
     */
    public static function invalidCustomBlocks(): iterable
    {
        yield 'empty kind' => ['', []];
        yield 'upper case' => ['Protocol', []];
        yield 'starts with a digit' => ['1a', []];
        yield 'too long' => [str_repeat('a', 65), []];
        yield 'empty key' => ['a', ['' => 'x']];
        yield 'long key' => ['a', [str_repeat('k', 65) => 'x']];
        yield 'numeric key' => ['a', [5 => 'x']];
        yield 'array value' => ['a', ['k' => [1]]];
        yield 'null value' => ['a', ['k' => null]];
        yield 'infinite value' => ['a', ['k' => INF]];
    }

    public function testRawDataWithAnInconsistentCustomKindOrMetaIsRefused(): void
    {
        self::assertNull(TextBlock::fromArray(['kind' => 'custom', 'text' => 'x', 'spans' => []]));
        self::assertNull(TextBlock::fromArray(['kind' => 'paragraph', 'text' => 'x', 'spans' => [], 'customKind' => 'note']));
        self::assertNull(TextBlock::fromArray(['kind' => 'custom', 'customKind' => 'Bad', 'text' => 'x', 'spans' => []]));
        self::assertNull(TextBlock::fromArray(['kind' => 'paragraph', 'text' => 'x', 'spans' => [], 'meta' => ['k' => [1]]]));
        self::assertNull(TextBlock::fromArray(['kind' => 'paragraph', 'text' => 'x', 'spans' => [], 'meta' => 'x']));
        self::assertNotNull(TextBlock::fromArray(['kind' => 'custom', 'customKind' => 'note', 'text' => 'x', 'spans' => [], 'meta' => ['k' => 'v']]));
    }

    public function testACustomBlockCannotBeQuotedOrHaveALevel(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TextBlock(BlockKind::Custom, 'x', quoted: true, customKind: 'note');
    }
}
