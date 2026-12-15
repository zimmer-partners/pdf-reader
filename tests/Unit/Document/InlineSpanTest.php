<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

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
}
