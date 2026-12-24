<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RemovedTextTest extends TestCase
{
    public function testKeepsPageTextAndReason(): void
    {
        $entry = new RemovedText(3, 'Seite 3', RemovalReason::PageNumber);

        self::assertSame(3, $entry->pdfPage);
        self::assertSame('Seite 3', $entry->text);
        self::assertSame(RemovalReason::PageNumber, $entry->reason);
    }

    public function testRefusesAPageBeforeTheFirst(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RemovedText(0, 'x', RemovalReason::Rotated);
    }

    public function testRefusesAnEmptyText(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RemovedText(1, " \n", RemovalReason::Rotated);
    }

    public function testRefusesATextOfNoBreakSpacesOnly(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RemovedText(1, "\u{00A0}\u{2007} \u{00A0}", RemovalReason::Rotated);
    }

    public function testRefusesATextOfFormatCharactersOnly(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RemovedText(1, "\u{200B}\u{FEFF}", RemovalReason::Rotated);
    }

    public function testKeepsATextWithAVisibleCharacterBetweenNoBreakSpaces(): void
    {
        self::assertSame("\u{00A0}x\u{00A0}", new RemovedText(1, "\u{00A0}x\u{00A0}", RemovalReason::Rotated)->text);
    }

    public function testTriesToListAText(): void
    {
        $text = RemovedText::tryToList(3, '23.5001.01', RemovalReason::DocumentNumberUnderTheTitle);

        self::assertNotNull($text);
        self::assertSame([3, '23.5001.01', RemovalReason::DocumentNumberUnderTheTitle], [$text->pdfPage, $text->text, $text->reason]);
    }

    public function testListsNoTextWithoutAVisibleCharacter(): void
    {
        self::assertNull(RemovedText::tryToList(1, "\u{200B}", RemovalReason::DocumentNumberUnderTheTitle));
        self::assertNull(RemovedText::tryToList(1, '', RemovalReason::FootnoteMarkerOfAHeading));
    }

    public function testListsNoTextOnAPageBeforeTheFirst(): void
    {
        self::assertNull(RemovedText::tryToList(0, 'Text', RemovalReason::PageNumber));
    }

    /** @return iterable<string, array{RemovalReason, bool}> */
    public static function reasons(): iterable
    {
        yield 'drawn twice' => [RemovalReason::DrawnTwice, false];
        yield 'written twice' => [RemovalReason::WrittenTwice, false];
        yield 'outside the page' => [RemovalReason::OutsideThePage, false];
        yield 'tab cut by the page edge' => [RemovalReason::TabCutByThePageEdge, false];
        yield 'rotated' => [RemovalReason::Rotated, true];
        yield 'squeezed text' => [RemovalReason::SqueezedText, false];
        yield 'unreadably small' => [RemovalReason::UnreadablySmall, true];
        yield 'page number' => [RemovalReason::PageNumber, false];
        yield 'running header or footer' => [RemovalReason::RunningHeaderOrFooter, false];
        yield 'contents page number' => [RemovalReason::ContentsPageNumber, false];
        yield 'text of a graphic' => [RemovalReason::TextOfAGraphic, true];
        yield 'document number under the title' => [RemovalReason::DocumentNumberUnderTheTitle, false];
        yield 'footnote marker of a heading' => [RemovalReason::FootnoteMarkerOfAHeading, true];
        yield 'bullet written as a letter' => [RemovalReason::BulletWrittenAsALetter, false];
        yield 'printers slug' => [RemovalReason::PrintersSlug, false];
        yield 'margin furniture' => [RemovalReason::MarginFurniture, false];
        yield 'watermark' => [RemovalReason::Watermark, false];
    }

    #[DataProvider('reasons')]
    public function testTellsALossFromARightfulRemoval(RemovalReason $reason, bool $isLoss): void
    {
        self::assertSame($isLoss, $reason->isLoss());
    }

    public function testEveryReasonIsCovered(): void
    {
        $covered = array_map(static fn(array $case): string => $case[0]->value, iterator_to_array(self::reasons(), false));
        $existing = array_map(static fn(RemovalReason $reason): string => $reason->value, RemovalReason::cases());
        sort($covered);
        sort($existing);

        self::assertSame($existing, $covered);
    }
}
