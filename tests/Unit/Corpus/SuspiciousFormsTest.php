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

    public function testARunOfSpacedLettersCountsOncePerBlock(): void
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

    public function testFiveSpacedLettersCountFourDoNot(): void
    {
        self::assertCount(1, (new SpacedLetters())->placesIn([$this->record(1, 'paragraph', 'Wort a b c d e Wort')]));
        self::assertSame([], (new SpacedLetters())->placesIn([$this->record(1, 'paragraph', 'Wort a b c d Wort')]));
    }

    public function testTheDifferentLettersOfARunAreCountedWithoutCase(): void
    {
        // Six letters, but only a, b and c: an upper and a lower case letter are the same letter.
        self::assertSame([], (new SpacedLetters())->placesIn([$this->record(1, 'paragraph', 'a A b B c C')]));
        self::assertCount(1, (new SpacedLetters())->placesIn([$this->record(1, 'paragraph', 'a A b B c D')]));
    }

    public function testALetterSpacedWordInCapitalsCounts(): void
    {
        self::assertCount(1, (new SpacedLetters())->placesIn([$this->record(1, 'heading', 'T A G E S O R D N U N G')]));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideRunsOfSingleLettersThatAreNoSpacedWord(): array
    {
        return [
            'four letters of a formula' => ['x R x W'],
            'letters of a formula with three different ones' => ['n n n n n X k X k'],
            'the same letter five times' => ['i i i i i'],
            'an enumeration of three' => ['Hallo a b c'],
            'the last letter glued to a digit' => ['a b c d1'],
            'an enumeration of four with an accent' => ["lettere b e c \u{00E8}"],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideRunsOfSingleLettersThatAreNoSpacedWord')]
    public function testARunOfFewOrRepeatedLettersIsNoSpacedWord(string $text): void
    {
        self::assertSame([], (new SpacedLetters())->placesIn([$this->record(1, 'paragraph', $text)]));
    }

    public function testAVeryLongRunOfSpacedLettersIsOnePlace(): void
    {
        $run = implode(' ', str_split(str_repeat('abcdefghij', 10_000)));

        self::assertCount(1, (new SpacedLetters())->placesIn([$this->record(1, 'paragraph', $run)]));
    }

    /** In a process of its own: a pattern compiled before with the JIT would ignore the limit. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testAFailingMatchIsAnErrorNotAZeroCount(): void
    {
        $messages = [];
        $records = [$this->record(1, 'heading', "f\u{00A8}ur b e s c h l i e s s t Finanz-"), $this->record(2, 'heading', 'Seite 2')];
        $backtrackLimit = (string) ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        foreach ([new SpacedLetters(), new LooseAccents(), new RepeatedPageLines(), new HyphenEndedHeadings()] as $form) {
            try {
                $form->placesIn($records);
                $messages[$form->name()] = 'no error';
            } catch (\RuntimeException $error) {
                $messages[$form->name()] = $error->getMessage();
            }
        }

        // PHPUnit itself needs the engine afterwards.
        ini_set('pcre.backtrack_limit', $backtrackLimit);

        foreach ($messages as $name => $message) {
            self::assertStringContainsString('could not be looked for', $message, $name);
        }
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

    public function testThePlaceTextIsCutByCharactersAndMarked(): void
    {
        $places = (new SingleWordParagraphs())->placesIn([
            $this->record(1, 'paragraph', str_repeat("\u{00FC}", 200)),
            $this->record(2, 'paragraph', str_repeat('a', SuspiciousForms::MAX_CHARACTERS_OF_A_PLACE)),
        ]);

        self::assertSame(str_repeat("\u{00FC}", SuspiciousForms::MAX_CHARACTERS_OF_A_PLACE) . ' ...', $places[0]['text']);
        self::assertSame(str_repeat('a', SuspiciousForms::MAX_CHARACTERS_OF_A_PLACE), $places[1]['text'], 'a text of the length is not cut');
    }

    public function testAWideCharacterCountsAsOneCharacterOfThePlace(): void
    {
        $places = (new SingleWordParagraphs())->placesIn([$this->record(1, 'paragraph', str_repeat("\u{4E2D}", 60))]);

        self::assertSame(str_repeat("\u{4E2D}", 60), $places[0]['text']);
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
