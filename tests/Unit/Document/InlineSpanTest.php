<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class InlineSpanTest extends TestCase
{
    public function testSpanRoundTripsThroughArray(): void
    {
        $span = new InlineSpan(4, 9, InlineSpanKind::Url, 'https://www.bs.ch');

        self::assertSame(['start' => 4, 'end' => 9, 'kind' => 'url', 'target' => 'https://www.bs.ch'], $span->toArray());
        self::assertEquals($span, InlineSpan::fromArray($span->toArray()));
    }

    public function testUnknownKindAndBrokenRangeAreRefused(): void
    {
        self::assertNull(InlineSpan::fromArray(['start' => 0, 'end' => 1, 'kind' => 'sparkle', 'target' => null]));
        self::assertNull(InlineSpan::fromArray(['start' => 5, 'end' => 2, 'kind' => 'url', 'target' => 'x']));
        self::assertNull(InlineSpan::fromArray(['start' => -1, 'end' => 2, 'kind' => 'url', 'target' => 'x']));
    }

    public function testParagraphKeepsItsSpansInTheRawData(): void
    {
        $block = TextBlock::paragraph('Satz weiter', [new InlineSpan(4, 4, InlineSpanKind::Footnote, '3')]);
        $data = $block->toArray();

        self::assertSame([['start' => 4, 'end' => 4, 'kind' => 'footnote', 'target' => '3']], $data['spans']);
        self::assertEquals($block, TextBlock::fromArray($data));
    }

    public function testSpansBeyondTheTextOrOverlappingAreRefused(): void
    {
        $outside = ['kind' => 'paragraph', 'text' => 'abc', 'spans' => [['start' => 1, 'end' => 9, 'kind' => 'url', 'target' => 'x']]];
        $overlap = ['kind' => 'paragraph', 'text' => 'abcdef', 'spans' => [
            ['start' => 0, 'end' => 4, 'kind' => 'url', 'target' => 'x'],
            ['start' => 2, 'end' => 5, 'kind' => 'url', 'target' => 'y'],
        ]];

        self::assertNull(TextBlock::fromArray($outside));
        self::assertNull(TextBlock::fromArray($overlap));
    }

    public function testTableCellKeepsItsSpans(): void
    {
        $cell = new TableCell('Total 5', spans: [new InlineSpan(7, 7, InlineSpanKind::Footnote, '1')]);

        self::assertEquals($cell, TableCell::fromArray($cell->toArray()));
    }

    public function testDocumentOfSchemaOneIsRefused(): void
    {
        self::assertSame(2, Document::SCHEMA_VERSION);
        self::assertNull(Document::fromArray(['schemaVersion' => 1, 'title' => null, 'blocks' => []]));
    }

    public function testACellWithOnlyAMarkerIsNotEmpty(): void
    {
        $marker = new InlineSpan(0, 0, InlineSpanKind::Footnote, '1');

        self::assertFalse((new TableCell('', spans: [$marker]))->isEmpty());
        self::assertTrue((new TableCell(''))->isEmpty());
    }

    public function testRawDataWithATextThatStillHasSymbolFontCharactersIsRefusedNotThrown(): void
    {
        $span = ['start' => 6, 'end' => 6, 'kind' => 'footnote', 'target' => '1'];
        $text = "\u{F0B7} abc\n";

        self::assertNull(TableCell::fromArray(['text' => $text, 'alignment' => 'left', 'bold' => false, 'italic' => false, 'indent' => 0, 'spans' => [$span]]));
        self::assertNull(TextBlock::fromArray(['kind' => 'paragraph', 'text' => $text, 'spans' => [$span]]));
        self::assertNull(Document::fromArray(['schemaVersion' => Document::SCHEMA_VERSION, 'title' => null, 'blocks' => [['kind' => 'paragraph', 'text' => $text, 'spans' => [$span]]]]));
    }

    public function testASpanOfAnImpossibleShapeIsRefused(): void
    {
        $shapes = [
            [0, 1, InlineSpanKind::Footnote, '1'],
            [0, 0, InlineSpanKind::Footnote, null],
            [0, 0, InlineSpanKind::Footnote, 'abc'],
            [0, 0, InlineSpanKind::Footnote, '0'],
            [0, 0, InlineSpanKind::Footnote, '1.5'],
            [0, 0, InlineSpanKind::Url, 'https://x.ch'],
            [0, 3, InlineSpanKind::Url, null],
            [0, 3, InlineSpanKind::Email, ''],
            [0, 3, InlineSpanKind::Doi, null],
            [0, 3, InlineSpanKind::Reference, ''],
        ];

        foreach ($shapes as [$start, $end, $kind, $target]) {
            try {
                new InlineSpan($start, $end, $kind, $target);
                self::fail('accepted: ' . $kind->value . ' ' . var_export($target, true));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }

            self::assertNull(InlineSpan::fromArray(['start' => $start, 'end' => $end, 'kind' => $kind->value, 'target' => $target]));
        }
    }

    public function testABlockOfAKindWithoutSpansRefusesThem(): void
    {
        $marker = new InlineSpan(0, 0, InlineSpanKind::Footnote, '1');

        foreach ([BlockKind::Heading, BlockKind::TableOfContents, BlockKind::Table, BlockKind::FigureHint, BlockKind::GraphicHint] as $kind) {
            try {
                new TextBlock($kind, 'x', spans: [$marker]);
                self::fail('accepted: ' . $kind->value);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testABlockRefusesSpansOutsideItsText(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TextBlock(BlockKind::Paragraph, 'ab', spans: [new InlineSpan(0, 5, InlineSpanKind::Url, 'x')]);
    }

    public function testEmphasisMayNestWithLinksAndFootnotes(): void
    {
        $text = 'Das neue IntranetBL hier';
        $boldWithLink = [new InlineSpan(0, 19, InlineSpanKind::Bold), new InlineSpan(9, 19, InlineSpanKind::Url, 'https://x.ch')];
        $boldWithFootnote = [new InlineSpan(0, 8, InlineSpanKind::Bold), new InlineSpan(4, 4, InlineSpanKind::Footnote, '1')];
        $linkWithBold = [new InlineSpan(0, 19, InlineSpanKind::Url, 'https://x.ch'), new InlineSpan(4, 8, InlineSpanKind::Italic)];

        self::assertTrue(InlineSpan::areValidFor($text, $boldWithLink));
        self::assertTrue(InlineSpan::areValidFor($text, $boldWithFootnote));
        self::assertTrue(InlineSpan::areValidFor($text, $linkWithBold));
    }

    public function testPartlyOverlappingNestedAndUnorderedSpansAreInvalid(): void
    {
        $text = 'Das neue IntranetBL hier';

        self::assertFalse(InlineSpan::areValidFor($text, [new InlineSpan(0, 10, InlineSpanKind::Bold), new InlineSpan(5, 15, InlineSpanKind::Url, 'x')]));
        self::assertFalse(InlineSpan::areValidFor($text, [new InlineSpan(0, 10, InlineSpanKind::Url, 'x'), new InlineSpan(2, 5, InlineSpanKind::Email, 'y')]));
        self::assertFalse(InlineSpan::areValidFor($text, [new InlineSpan(0, 10, InlineSpanKind::Url, 'x'), new InlineSpan(4, 4, InlineSpanKind::Footnote, '1')]));
        self::assertFalse(InlineSpan::areValidFor($text, [new InlineSpan(4, 6, InlineSpanKind::Bold), new InlineSpan(0, 10, InlineSpanKind::Italic)]));
        self::assertFalse(InlineSpan::areValidFor($text, [new InlineSpan(0, 2, InlineSpanKind::Bold), new InlineSpan(0, 5, InlineSpanKind::Italic)]));
    }

    public function testASiblingAfterANestedSpanIsValid(): void
    {
        $spans = [
            new InlineSpan(0, 8, InlineSpanKind::Bold),
            new InlineSpan(4, 4, InlineSpanKind::Footnote, '1'),
            new InlineSpan(8, 8, InlineSpanKind::Footnote, '2'),
            new InlineSpan(9, 12, InlineSpanKind::Url, 'x'),
        ];

        self::assertTrue(InlineSpan::areValidFor('Das neue IntranetBL', $spans));
    }

    public function testAnEmphasisSpanNeedsAWidthAndHasNoTarget(): void
    {
        foreach ([InlineSpanKind::Bold, InlineSpanKind::Italic] as $kind) {
            foreach ([[2, 2, null], [0, 3, 'x']] as [$start, $end, $target]) {
                try {
                    new InlineSpan($start, $end, $kind, $target);
                    self::fail('accepted: ' . $kind->value);
                } catch (\InvalidArgumentException) {
                    self::addToAssertionCount(1);
                }

                self::assertNull(InlineSpan::fromArray(['start' => $start, 'end' => $end, 'kind' => $kind->value, 'target' => $target]));
            }
        }
    }

    public function testACellWithNestedSpansRoundTrips(): void
    {
        $cell = new TableCell('Das neue IntranetBL', spans: [
            new InlineSpan(0, 8, InlineSpanKind::Bold),
            new InlineSpan(4, 4, InlineSpanKind::Footnote, '1'),
            new InlineSpan(9, 19, InlineSpanKind::Italic),
        ]);

        self::assertEquals($cell, TableCell::fromArray($cell->toArray()));
    }

    public function testNothingButEmphasisMayLieInsideALinkAtAnyDepth(): void
    {
        $text = 'abcdefghij more';
        $spans = [
            new InlineSpan(0, 10, InlineSpanKind::Url, 'https://x'),
            new InlineSpan(2, 5, InlineSpanKind::Bold),
            new InlineSpan(3, 3, InlineSpanKind::Footnote, '1'),
        ];

        self::assertFalse(InlineSpan::areValidFor($text, $spans));
        self::assertNull(TableCell::fromArray(array_replace((new TableCell($text))->toArray(), ['spans' => array_map(static fn(InlineSpan $span): array => $span->toArray(), $spans)])));
    }
}
