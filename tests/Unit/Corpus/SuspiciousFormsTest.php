<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\HyphenEndedHeadings;
use PdfReader\Corpus\LooseAccents;
use PdfReader\Corpus\RepeatedPageLines;
use PdfReader\Corpus\SingleWordParagraphs;
use PdfReader\Corpus\SpacedLetters;
use PdfReader\Corpus\SuspiciousForm;
use PdfReader\Corpus\SuspiciousForms;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class SuspiciousFormsTest extends TestCase
{
    public function testAParagraphOfOneWordCounts(): void
    {
        $places = (new SingleWordParagraphs())->placesIn([$this->record(3, 'paragraph', 'Annexe')]);

        self::assertSame([['page' => 3, 'text' => 'Annexe']], $places);
    }

    public function testAParagraphOfTwoWordsOrAHeadingOfOneDoesNotCount(): void
    {
        $places = (new SingleWordParagraphs())->placesIn([
            $this->record(1, 'paragraph', 'Annexe 1'),
            $this->record(1, 'heading', 'Annexe'),
        ]);

        self::assertSame([], $places);
    }

    public function testALineFirstOnFourOfFivePagesCountsOncePerPage(): void
    {
        $records = [];

        foreach ([1, 2, 3, 4] as $page) {
            $records[] = $this->record($page, 'paragraph', 'Drucksache 20/6300 – ' . ($page + 10) . ' –');
            $records[] = $this->record($page, 'paragraph', 'Text der Seite ' . str_repeat('x', $page));
        }

        $records[] = $this->record(5, 'paragraph', 'Text der letzten Seite');

        $places = (new RepeatedPageLines())->placesIn($records);

        self::assertSame([1, 2, 3, 4], array_column($places, 'page'));
        self::assertSame('Drucksache 20/6300 – 11 –', $places[0]['text']);
    }

    public function testALineOnTwoPagesIsNoRepeatedLine(): void
    {
        $records = [];

        foreach ([1, 2, 3, 4, 5] as $page) {
            $first = $page <= 2 ? 'Drucksache 20/6300 – ' . $page . ' –' : 'Anfang ' . str_repeat('y', $page);
            $records[] = $this->record($page, 'paragraph', $first);
            $records[] = $this->record($page, 'paragraph', 'Ende der Seite ' . str_repeat('x', $page));
        }

        self::assertSame([], (new RepeatedPageLines())->placesIn($records));
    }

    public function testALineOnTooSmallAShareOfThePagesIsNoRepeatedLine(): void
    {
        $records = [];

        foreach (range(1, 20) as $page) {
            $first = $page <= 3 ? 'Drucksache – ' . $page . ' –' : 'Anfang ' . str_repeat('y', $page);
            $records[] = $this->record($page, 'paragraph', $first);
            $records[] = $this->record($page, 'paragraph', 'Ende ' . str_repeat('x', $page));
        }

        self::assertSame([], (new RepeatedPageLines())->placesIn($records));
    }

    public function testARepeatedLineNeedsThreeLetters(): void
    {
        $records = [];

        foreach ([1, 2, 3, 4] as $page) {
            $records[] = $this->record($page, 'paragraph', '– ' . $page . ' –');
            $records[] = $this->record($page, 'paragraph', 'Text der Seite ' . str_repeat('x', $page));
        }

        self::assertSame([], (new RepeatedPageLines())->placesIn($records));
    }

    public function testBlocksWithoutAPageAreNoPageLines(): void
    {
        $records = [];

        foreach ([1, 2, 3, 4] as $ignored) {
            $records[] = $this->record(0, 'paragraph', 'Drucksache 20/6300');
        }

        self::assertSame([], (new RepeatedPageLines())->placesIn($records));
    }

    public function testALooseAccentGluedToALetterCounts(): void
    {
        $places = (new LooseAccents())->placesIn([$this->record(2, 'paragraph', "f\u{00A8}ur die Sch\u{00A8}uler")]);

        self::assertSame([['page' => 2, 'text' => "f\u{00A8}ur die Sch\u{00A8}uler"], ['page' => 2, 'text' => "f\u{00A8}ur die Sch\u{00A8}uler"]], $places);
    }

    public function testAnAccentBetweenSpacesDoesNotCount(): void
    {
        self::assertSame([], (new LooseAccents())->placesIn([$this->record(2, 'paragraph', 'a ^ b')]));
    }

    public function testFourSingleLettersInARowCountOnce(): void
    {
        $places = (new SpacedLetters())->placesIn([$this->record(1, 'paragraph', 'Der Rat b e s c h l i e s s t :')]);

        self::assertSame([['page' => 1, 'text' => 'Der Rat b e s c h l i e s s t :']], $places);
    }

    public function testThreeSingleLettersOrLettersAfterANumberDoNotCount(): void
    {
        $places = (new SpacedLetters())->placesIn([
            $this->record(1, 'paragraph', 'a b c'),
            $this->record(1, 'paragraph', 'Art. 5 a b'),
        ]);

        self::assertSame([], $places);
    }

    public function testAHeadingThatEndsWithAHyphenCounts(): void
    {
        $places = (new HyphenEndedHeadings())->placesIn([
            $this->record(4, 'heading', 'Finanz-'),
            $this->record(5, 'heading', "Verkehrs\u{2010} "),
        ]);

        self::assertSame([['page' => 4, 'text' => 'Finanz-'], ['page' => 5, 'text' => "Verkehrs\u{2010} "]], $places);
    }

    public function testADashAfterASpaceOrAParagraphDoesNotCount(): void
    {
        $places = (new HyphenEndedHeadings())->placesIn([
            $this->record(4, 'heading', 'Finanzen –'),
            $this->record(4, 'heading', 'Finanzen -'),
            $this->record(4, 'paragraph', 'Finanz-'),
        ]);

        self::assertSame([], $places);
    }

    public function testThePlaceTextIsCut(): void
    {
        $places = (new SingleWordParagraphs())->placesIn([$this->record(1, 'paragraph', str_repeat('a', 200))]);

        self::assertSame(SuspiciousForms::MAX_CHARACTERS_OF_A_PLACE, mb_strlen($places[0]['text']));
    }

    public function testAllNamesTheFiveFormsInTheirOrder(): void
    {
        self::assertSame(
            ['single-word-paragraphs', 'repeated-page-lines', 'loose-accents', 'spaced-letters', 'hyphen-ended-headings'],
            array_map(static fn(SuspiciousForm $form): string => $form->name(), SuspiciousForms::all()),
        );
    }

    public function testTheRecordsOfADocumentCarryKindPageAndTextWithMarkers(): void
    {
        $document = new Document('Titel', [
            TextBlock::heading('Einleitung', 1, null)->onPage(2, '1'),
            TextBlock::paragraph('Laut Statistik', [new InlineSpan(14, 14, InlineSpanKind::Footnote, '3')])->onPage(3, '2'),
            TextBlock::paragraph('Ohne Seite'),
        ]);

        self::assertSame([
            ['page' => 2, 'kind' => 'heading', 'text' => 'Einleitung'],
            ['page' => 3, 'kind' => 'paragraph', 'text' => 'Laut Statistik3'],
            ['page' => 0, 'kind' => 'paragraph', 'text' => 'Ohne Seite'],
        ], SuspiciousForms::recordsOf($document));
    }

    /** @return array{page: int, kind: string, text: string} */
    private function record(int $page, string $kind, string $text): array
    {
        return ['page' => $page, 'kind' => $kind, 'text' => $text];
    }
}
