<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\ReferenceRule;
use PdfReader\Structure\InlineSpanBuilder;
use PHPUnit\Framework\TestCase;

final class InlineSpanBuilderTest extends TestCase
{
    public function testAPlainTextHasNoSpans(): void
    {
        self::assertSame(['Ein Satz.', []], (new InlineSpanBuilder())->split('Ein Satz.'));
    }

    public function testAnEmptyTextHasNoSpans(): void
    {
        self::assertSame(['', []], (new InlineSpanBuilder())->split(''));
    }

    public function testAWebAddressIsASpanOverExactlyTheAddressAndTheFullStopStaysOutside(): void
    {
        self::assertEquals(
            ['Siehe https://www.bs.ch/x.', [new InlineSpan(6, 25, InlineSpanKind::Url, 'https://www.bs.ch/x')]],
            (new InlineSpanBuilder())->split('Siehe https://www.bs.ch/x.'),
        );
    }

    public function testAnAddressThatStartsWithWwwLinksOverHttps(): void
    {
        self::assertEquals(
            ['www.bs.ch', [new InlineSpan(0, 9, InlineSpanKind::Url, 'https://www.bs.ch')]],
            (new InlineSpanBuilder())->split('www.bs.ch'),
        );
    }

    public function testAClosingParenthesisOutsideTheAddressStaysText(): void
    {
        self::assertEquals(
            ['(siehe https://bs.ch/a)', [new InlineSpan(7, 22, InlineSpanKind::Url, 'https://bs.ch/a')]],
            (new InlineSpanBuilder())->split('(siehe https://bs.ch/a)'),
        );
    }

    public function testAnEmailAddressLinksToMailto(): void
    {
        self::assertEquals(
            ['Mail an info@bs.ch', [new InlineSpan(8, 18, InlineSpanKind::Email, 'mailto:info@bs.ch')]],
            (new InlineSpanBuilder())->split('Mail an info@bs.ch'),
        );
    }

    public function testADoiLinksButTheWordDoiStaysText(): void
    {
        self::assertEquals(
            ['doi: 10.1000/x', [new InlineSpan(5, 14, InlineSpanKind::Doi, 'https://doi.org/10.1000/x')]],
            (new InlineSpanBuilder())->split('doi: 10.1000/x'),
        );
    }

    public function testADoiLeavesTheClosingPunctuationOutside(): void
    {
        self::assertEquals(
            ['doi: 10.1000/abc).', [new InlineSpan(5, 16, InlineSpanKind::Doi, 'https://doi.org/10.1000/abc')]],
            (new InlineSpanBuilder())->split('doi: 10.1000/abc).'),
        );
    }

    public function testAnAddressEndsBeforeAFootnoteMarker(): void
    {
        self::assertEquals(
            [
                'Siehe https://bs.ch weiter',
                [new InlineSpan(6, 19, InlineSpanKind::Url, 'https://bs.ch'), new InlineSpan(19, 19, InlineSpanKind::Footnote, '3')],
            ],
            (new InlineSpanBuilder())->split('Siehe https://bs.ch' . FootnoteMarker::encode(3) . ' weiter'),
        );
    }

    public function testFootnoteMarkerBecomesAZeroWidthSpan(): void
    {
        self::assertEquals(
            ['Ein Satz weiter', [new InlineSpan(8, 8, InlineSpanKind::Footnote, '12')]],
            (new InlineSpanBuilder())->split('Ein Satz' . FootnoteMarker::encode(12) . ' weiter'),
        );
    }

    public function testLoneMarkerCharactersAreRemovedFromTheText(): void
    {
        self::assertSame(['ab', []], (new InlineSpanBuilder())->split('a' . FootnoteMarker::START . 'b'));
    }

    public function testOffsetsCountCharactersNotBytes(): void
    {
        self::assertEquals(
            ['Grüße https://a.ch', [new InlineSpan(6, 18, InlineSpanKind::Url, 'https://a.ch')]],
            (new InlineSpanBuilder())->split('Grüße https://a.ch'),
        );
    }

    public function testAReferenceFromTheConventionsLinksThroughTheUrlTemplate(): void
    {
        $builder = new InlineSpanBuilder($this->conventionsWithReferences());

        self::assertEquals(
            ['siehe 23.5123.01.', [new InlineSpan(6, 16, InlineSpanKind::Reference, '/read/23.5123.01')]],
            $builder->split('siehe 23.5123.01.'),
        );
    }

    public function testTheReferenceInTheTargetIsUrlEncoded(): void
    {
        $builder = new InlineSpanBuilder(new Conventions(referencePattern: 'Nr\. \d+', referenceUrlTemplate: '/r/{number}'));

        self::assertEquals(
            ['Nr. 5', [new InlineSpan(0, 5, InlineSpanKind::Reference, '/r/Nr.%205')]],
            $builder->split('Nr. 5'),
        );
    }

    public function testWithoutAReferencePatternADocumentNumberStaysText(): void
    {
        self::assertSame(['Geschäft 23.5123.01', []], (new InlineSpanBuilder())->split('Geschäft 23.5123.01'));
    }

    public function testAnAddressWinsOverAReferenceInsideIt(): void
    {
        $builder = new InlineSpanBuilder($this->conventionsWithReferences());

        self::assertEquals(
            ['https://x.ch/23.5123.01', [new InlineSpan(0, 23, InlineSpanKind::Url, 'https://x.ch/23.5123.01')]],
            $builder->split('https://x.ch/23.5123.01'),
        );
    }

    public function testInvalidUtf8GivesPlainTextWithoutMarkers(): void
    {
        self::assertSame(["a\xFF b", []], (new InlineSpanBuilder())->split("a\xFF" . FootnoteMarker::encode(1) . ' b'));
    }

    public function testAHeadingLosesItsMarkersAndHasNoSpans(): void
    {
        $block = (new InlineSpanBuilder())->block(TextBlock::heading('Titel' . FootnoteMarker::encode(1), 2, 'a-1'));

        self::assertSame('Titel', $block->text);
        self::assertSame([], $block->spans);
        self::assertSame(2, $block->level);
        self::assertSame('a-1', $block->anchor);
    }

    public function testATableOfContentsLosesTheMarkersOfItsTitleAndEntries(): void
    {
        $block = (new InlineSpanBuilder())->block(TextBlock::tableOfContents(
            'Inhalt' . FootnoteMarker::encode(1),
            [new TocEntry('Kapitel' . FootnoteMarker::encode(2), 1, 'k-1')],
        ));

        self::assertSame('Inhalt', $block->text);
        self::assertEquals([new TocEntry('Kapitel', 1, 'k-1')], $block->entries);
    }

    public function testAParagraphKeepsItsPropertiesAndGetsSpans(): void
    {
        $block = (new InlineSpanBuilder())->block(TextBlock::paragraph('Text' . FootnoteMarker::encode(4))->asQuote());

        self::assertSame('Text', $block->text);
        self::assertTrue($block->quoted);
        self::assertEquals([new InlineSpan(4, 4, InlineSpanKind::Footnote, '4')], $block->spans);
    }

    public function testAListItemKeepsItsMarkerAndLevel(): void
    {
        $block = (new InlineSpanBuilder())->block(TextBlock::listItem('a)', 2, 'Punkt www.bs.ch'));

        self::assertSame('a)', $block->marker);
        self::assertSame(2, $block->level);
        self::assertEquals([new InlineSpan(6, 15, InlineSpanKind::Url, 'https://www.bs.ch')], $block->spans);
    }

    public function testAFootnoteKeepsItsNumbers(): void
    {
        $block = (new InlineSpanBuilder())->block(TextBlock::footnote(7, '2', 'Quelle: info@bs.ch'));

        self::assertSame(7, $block->number);
        self::assertSame('2', $block->marker);
        self::assertEquals([new InlineSpan(8, 18, InlineSpanKind::Email, 'mailto:info@bs.ch')], $block->spans);
    }

    public function testACellKeepsItsFormattingAndGetsSpans(): void
    {
        $cell = (new InlineSpanBuilder())->cell(new TableCell('www.bs.ch' . FootnoteMarker::encode(1), CellAlignment::Right, true, true, 2));

        self::assertSame('www.bs.ch', $cell->text);
        self::assertSame(CellAlignment::Right, $cell->alignment);
        self::assertTrue($cell->bold);
        self::assertTrue($cell->italic);
        self::assertSame(2, $cell->indent);
        self::assertEquals([new InlineSpan(0, 9, InlineSpanKind::Url, 'https://www.bs.ch'), new InlineSpan(9, 9, InlineSpanKind::Footnote, '1')], $cell->spans);
    }

    public function testACellKeepsItsColspanAndItsRowspan(): void
    {
        $cell = (new InlineSpanBuilder())->cell(new TableCell('www.bs.ch', colspan: 2, rowspan: 3));

        self::assertSame(2, $cell->colspan);
        self::assertSame(3, $cell->rowspan);
    }

    public function testADocumentKeepsItsTitleAndTheStructureOfItsTables(): void
    {
        $table = TextBlock::table([
            new TableRow([new TableCell('Name'), new TableCell('Wert')], true),
            new TableRow([new TableCell('a' . FootnoteMarker::encode(1)), new TableCell('b')]),
        ]);

        $result = (new InlineSpanBuilder())->document(new Document('Titel', [TextBlock::paragraph('Satz.'), $table, TextBlock::figureHint(2, 3)]));

        self::assertSame('Titel', $result->title);
        self::assertCount(3, $result->blocks);
        self::assertTrue($result->blocks[1]->rows[0]->header);
        self::assertFalse($result->blocks[1]->rows[1]->header);
        self::assertSame('a', $result->blocks[1]->rows[1]->cells[0]->text);
        self::assertEquals([new InlineSpan(1, 1, InlineSpanKind::Footnote, '1')], $result->blocks[1]->rows[1]->cells[0]->spans);
        self::assertEquals(TextBlock::figureHint(2, 3), $result->blocks[2]);
    }

    public function testARealPatternThatDoesNotCompileIsRefusedByTheConventions(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new InlineSpanBuilder(new Conventions(referencePattern: '(abc', referenceUrlTemplate: '/{number}'));
    }

    public function testAVeryLongTextWithManyMatchesIsSplitInLinearTime(): void
    {
        $text = str_repeat('Wort' . FootnoteMarker::encode(1) . ' ', 40_000);
        $start = microtime(true);

        [$plain, $spans] = (new InlineSpanBuilder())->split($text);

        self::assertCount(40_000, $spans);
        self::assertSame(200_000, mb_strlen($plain));
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    private function conventionsWithReferences(): Conventions
    {
        return new Conventions(referencePattern: '\d{2}\.\d{4}\.\d{2}', referenceUrlTemplate: '/read/{number}');
    }

    public function testCellEmphasisIsMovedToTheOffsetsOfThePlainText(): void
    {
        $marker = FootnoteMarker::encode(2);
        $cell = new TableCell('Das neue' . $marker . ' IntranetBL', spans: [new InlineSpan(0, 8 + mb_strlen($marker), InlineSpanKind::Bold)]);

        $result = (new InlineSpanBuilder())->cell($cell);

        self::assertSame('Das neue IntranetBL', $result->text);
        self::assertEquals([new InlineSpan(0, 8, InlineSpanKind::Bold), new InlineSpan(8, 8, InlineSpanKind::Footnote, '2')], $result->spans);
    }

    public function testEmphasisPartlyOverALinkIsCutAtTheLink(): void
    {
        $cell = new TableCell('Siehe www.bs.ch hier', spans: [new InlineSpan(0, 10, InlineSpanKind::Bold)]);

        $spans = (new InlineSpanBuilder())->cell($cell)->spans;

        self::assertEquals([
            new InlineSpan(0, 6, InlineSpanKind::Bold),
            new InlineSpan(6, 15, InlineSpanKind::Url, 'https://www.bs.ch'),
            new InlineSpan(6, 10, InlineSpanKind::Bold),
        ], $spans);
    }

    public function testEmphasisAfterAMarkerListKeepsItsOffsets(): void
    {
        $text = 'Statistik' . FootnoteMarker::encode(2) . ', ' . FootnoteMarker::encode(3) . 'Basel';
        $start = mb_strlen($text) - 5;

        $result = (new InlineSpanBuilder())->cell(new TableCell($text, spans: [new InlineSpan($start, $start + 5, InlineSpanKind::Bold)]));

        $bold = array_values(array_filter($result->spans, static fn(InlineSpan $span): bool => $span->kind === InlineSpanKind::Bold));
        self::assertSame('Basel', mb_substr($result->text, $bold[0]->start, $bold[0]->end - $bold[0]->start));
    }

    public function testACustomBlockGetsItsMarkersAsSpansAndKeepsItsKindAndMeta(): void
    {
        $block = TextBlock::custom('note', 'Text ' . FootnoteMarker::encode(1) . ' www.bs.ch', meta: ['a' => 1]);

        $result = (new InlineSpanBuilder())->block($block);

        self::assertSame('Text  www.bs.ch', $result->text);
        self::assertSame('note', $result->customKind);
        self::assertSame(['a' => 1], $result->meta);
        self::assertCount(2, $result->spans);
    }

    public function testEveryReferenceRuleLinksToItsOwnAddress(): void
    {
        $builder = new InlineSpanBuilder(new Conventions(referenceRules: [
            new ReferenceRule('\d{2}\.\d{4}\.\d{2}', '/read/{number}'),
            new ReferenceRule('\d{2}\.\d{4}(?!\.\d)', '/{number}'),
        ]));

        [$text, $spans] = $builder->split('Vgl. 23.5123.01 und 23.5123.');

        self::assertSame('Vgl. 23.5123.01 und 23.5123.', $text);
        self::assertSame(
            [[5, 15, '/read/23.5123.01'], [20, 27, '/23.5123']],
            array_map(static fn(InlineSpan $span): array => [$span->start, $span->end, $span->target], $spans),
        );
    }

    public function testThePairComesBeforeTheRulesAndTheFirstRuleWins(): void
    {
        $builder = new InlineSpanBuilder(new Conventions(
            referencePattern: 'A\d',
            referenceUrlTemplate: '/pair/{number}',
            referenceRules: [new ReferenceRule('[AB]\d', '/first/{number}'), new ReferenceRule('B\d', '/second/{number}')],
        ));

        [, $spans] = $builder->split('A1 B2');

        self::assertSame(['/pair/A1', '/first/B2'], array_map(static fn(InlineSpan $span): ?string => $span->target, $spans));
    }

    public function testRulesMayUseTheSameGroupNameAndAWebAddressWins(): void
    {
        $builder = new InlineSpanBuilder(new Conventions(referenceRules: [
            new ReferenceRule('A(?<n>\d)', '/a/{number}'),
            new ReferenceRule('B(?<n>\d)', '/b/{number}'),
        ]));

        [, $spans] = $builder->split('B7 www.example.org/A1');

        self::assertSame(['/b/B7', 'https://www.example.org/A1'], array_map(static fn(InlineSpan $span): ?string => $span->target, $spans));
    }
}
