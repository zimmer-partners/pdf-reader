<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Tests\Support\Fixtures;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\TextReflower;
use PHPUnit\Framework\TestCase;

final class TextReflowerTest extends TestCase
{
    private const PAGE_BREAK = "\f";

    public function testRecognisesTheTitleBeforeTheDocumentNumberOfTheMotion(): void
    {
        $text = (new TextReflower())->reflow(Fixtures::text('motion-23.5123.01.txt'));

        self::assertSame(
            'Motion betreffend Schaffung einer Fachstelle «Schule und Kultur» nach dem Vorbild des Kanton Zürichs - aus bestehenden Ressourcen',
            $text->title,
        );
    }

    public function testFormsTheParagraphsOfTheMotion(): void
    {
        $blocks = (new TextReflower())->reflow(Fixtures::text('motion-23.5123.01.txt'))->blocks;
        $texts = array_map(static fn(TextBlock $block): string => $block->text, $blocks);

        self::assertCount(8, $blocks);
        self::assertStringStartsWith('Der Kanton Basel-Stadt verfügt über eine Vielfalt', $texts[0]);
        self::assertStringEndsWith('um nur einige zu nennen.', $texts[0]);
        self::assertStringStartsWith('Der Kanton Zürich unterhält eine Fachstelle', $texts[1]);
        self::assertStringEndsWith('selbst künstlerisch tätig zu werden.', $texts[1]);
        self::assertStringStartsWith('Die Fachstelle stellt den Bezug zum Schulstoff', $texts[2]);
        self::assertStringEndsWith('eigene kulturelle Identität zu entwickeln.', $texts[2]);
        foreach ($texts as $text) {
            self::assertStringNotContainsString("\n", $text);
            self::assertStringNotContainsString('  ', $text);
        }
        self::assertStringNotContainsString('23.5123.01', implode(' ', $texts), 'the number line belongs to the title and is dropped');
    }

    public function testJoinsTheSignatureListOverThePageBreak(): void
    {
        $blocks = (new TextReflower())->reflow(Fixtures::text('motion-23.5123.01.txt'))->blocks;
        $last = $blocks[array_key_last($blocks)]->text;

        // The last line of the final paragraph fills the whole width, so the signature list cannot be told apart from it
        // and stays attached. What matters: the names that the PDF splits over two pages are whole again.
        self::assertStringContainsString('Michela Seggiani, Jean-Luc Perret', $last);
        self::assertStringEndsWith('Johannes Sieber', $last);
    }

    public function testHasNoTitleWhenTheNumberIsSeparatedFromTheLinesAboveByABlankLine(): void
    {
        $text = (new TextReflower())->reflow(Fixtures::text('schr-26.5413.02.txt'));

        self::assertNull($text->title);
        self::assertStringContainsString('26.5413.02', implode(' ', array_map(static fn(TextBlock $b): string => $b->text, $text->blocks)));
    }

    public function testJoinsNumberedListItemsWithTheirText(): void
    {
        $blocks = (new TextReflower())->reflow(Fixtures::text('schr-26.5413.02.txt'))->blocks;
        $texts = array_map(static fn(TextBlock $block): string => $block->text, $blocks);

        $firstItem = array_values(array_filter($texts, static fn(string $text): bool => str_starts_with($text, '1. ')));
        self::assertNotEmpty($firstItem);
        self::assertStringContainsString('Quartier-flohmarkt WETTSTEIN_AUTOFREI', $firstItem[0]);
        self::assertNotContains('1.', $texts, 'a list number never stands alone');
    }

    public function testKeepsTheShortDecisionAsItIs(): void
    {
        $text = (new TextReflower())->reflow(Fixtures::text('beschluss-1999.txt'));

        self::assertNotEmpty($text->blocks);
        self::assertLessThan(400, mb_strlen(implode(' ', array_map(static fn(TextBlock $b): string => $b->text, $text->blocks))));
    }

    public function testJoinsTheLinesOfAParagraphWithSingleSpaces(): void
    {
        $blocks = $this->reflowToTexts("Der Kanton verfügt über\neine Vielfalt an Angeboten für\nSchulen jeglicher Schulstufe.\n");

        self::assertSame(['Der Kanton verfügt über eine Vielfalt an Angeboten für Schulen jeglicher Schulstufe.'], $blocks);
    }

    public function testStartsAParagraphAtABlankLine(): void
    {
        self::assertSame(
            ['Erster Absatz mit mehreren Zeilen und', 'Zweiter Absatz.'],
            $this->reflowToTexts("Erster Absatz mit\nmehreren Zeilen und\n\nZweiter Absatz.\n"),
        );
    }

    public function testEndsAParagraphAtASentenceEndOnAShortLine(): void
    {
        $long = 'Dies ist eine lange Zeile, die ungefähr so breit ist wie eine typische Zeile im Dokument';
        $text = "$long\n$long\nHier endet der Absatz.\nNeuer Absatz beginnt hier und läuft\n$long\n";

        $blocks = $this->reflowToTexts($text);

        self::assertCount(2, $blocks);
        self::assertStringEndsWith('Hier endet der Absatz.', $blocks[0]);
        self::assertStringStartsWith('Neuer Absatz beginnt hier', $blocks[1]);
    }

    public function testJoinsAWordThatWasHyphenatedAtTheLineEnd(): void
    {
        self::assertSame(
            ['Die Verwaltung des Kantons arbeitet.'],
            $this->reflowToTexts("Die Verwal-\ntung des Kantons arbeitet.\n"),
        );
    }

    public function testKeepsTheHyphenOfAnEnumerationBeforeAConjunction(): void
    {
        self::assertSame(
            ['Änderung von Bau- und Strassenlinien sowie Zu- oder Wegfahrten.'],
            $this->reflowToTexts("Änderung von Bau-\nund Strassenlinien sowie Zu-\noder Wegfahrten.\n"),
        );
    }

    public function testReadsThePageNumberWordsFromTheConventions(): void
    {
        $text = "Page 1\nErste Seite Text.\n1" . self::PAGE_BREAK . "2\nZweite Seite Text.\nPage 2 of 2";
        $english = new Conventions(pageWord: 'Page', pageOfWords: ['of']);

        self::assertSame(['Erste Seite Text.', 'Zweite Seite Text.'], array_map(static fn(TextBlock $block): string => $block->text, (new TextReflower(conventions: $english))->reflow($text)->blocks));
        self::assertNotSame(['Erste Seite Text.', 'Zweite Seite Text.'], $this->reflowToTexts($text));
    }

    public function testTheNumberLineOfTheTitleHasTheShapeOfTheDefaultBusinessNumber(): void
    {
        $title = 'Motion betreffend Schaffung einer Fachstelle für die Kultur';

        foreach (['23.5123.01', '23.5123', '23.51234.123'] as $number) {
            self::assertSame($title, (new TextReflower())->reflow($title . "\n" . $number . "\nText.")->title, $number);
        }
        foreach (['2024/123', '23.5123.1234', '23.5', 'x23.5123.01'] as $number) {
            self::assertNull((new TextReflower())->reflow($title . "\n" . $number . "\nText.")->title, $number);
        }
    }

    public function testTheNumberLineOfTheTitleIsReadFromTheConventions(): void
    {
        $title = 'Motion betreffend Schaffung einer Fachstelle für die Kultur';
        $reflower = new TextReflower(conventions: new Conventions(businessNumberPattern: '\d{4}\/\d{3}|[A-Z]{2}-\d+'));

        self::assertSame($title, $reflower->reflow($title . "\n2024/123\nText.")->title);
        self::assertSame($title, $reflower->reflow($title . "\nAB-17\nText.")->title);
        self::assertNull($reflower->reflow($title . "\n23.5123.01\nText.")->title);
        self::assertNull($reflower->reflow($title . "\n2024/123 und mehr\nText.")->title);
    }

    public function testListsThePageNumbersAndRunningLinesItRemovesOnTheirPdfPages(): void
    {
        // The sentences differ in a word, not only in the page number: else they would repeat as a running footer.
        $page = static fn(int $number, string $subject): string => "Bericht des Regierungsrates\nEin ganz gewöhnlicher Satz über {$subject}.\nSeite {$number}";
        // The second page is empty: the PDF pages of the others are 1, 3 and 4.
        $text = $page(1, 'Schulen') . self::PAGE_BREAK . self::PAGE_BREAK . $page(3, 'Strassen') . self::PAGE_BREAK . $page(4, 'Parks') . self::PAGE_BREAK;

        $result = (new TextReflower())->reflowWithRemovedTexts($text);

        self::assertEquals((new TextReflower())->reflow($text), $result->document);
        self::assertSame(['Ein ganz gewöhnlicher Satz über Schulen.', 'Ein ganz gewöhnlicher Satz über Strassen.', 'Ein ganz gewöhnlicher Satz über Parks.'], array_map(static fn(TextBlock $block): string => $block->text, $result->document->blocks));
        self::assertEquals([
            new RemovedText(1, 'Seite 1', RemovalReason::PageNumber),
            new RemovedText(3, 'Seite 3', RemovalReason::PageNumber),
            new RemovedText(4, 'Seite 4', RemovalReason::PageNumber),
            new RemovedText(1, 'Bericht des Regierungsrates', RemovalReason::RunningHeaderOrFooter),
            new RemovedText(3, 'Bericht des Regierungsrates', RemovalReason::RunningHeaderOrFooter),
            new RemovedText(4, 'Bericht des Regierungsrates', RemovalReason::RunningHeaderOrFooter),
        ], $result->removedTexts);
    }

    public function testListsTheDocumentNumberUnderTheTitleButNotTheTitle(): void
    {
        $title = 'Motion betreffend Schaffung einer Fachstelle für die Kultur';

        $result = (new TextReflower())->reflowWithRemovedTexts($title . "\n23.5123.01\nText.");

        self::assertSame($title, $result->document->title);
        self::assertEquals([new RemovedText(1, '23.5123.01', RemovalReason::DocumentNumberUnderTheTitle)], $result->removedTexts);
    }

    public function testListsTheDocumentNumberOfTheMotionOnItsFirstPage(): void
    {
        $removed = (new TextReflower())->reflowWithRemovedTexts(Fixtures::text('motion-23.5123.01.txt'))->removedTexts;
        $numbers = array_values(array_filter($removed, static fn(RemovedText $entry): bool => $entry->reason === RemovalReason::DocumentNumberUnderTheTitle));

        self::assertEquals([new RemovedText(1, '23.5123.01', RemovalReason::DocumentNumberUnderTheTitle)], $numbers);
    }

    public function testListsNoEntryForARunningLineWithoutAVisibleCharacter(): void
    {
        $pages = [];
        foreach (['Schulen', 'Strassen', 'Parks'] as $subject) {
            $pages[] = "\u{00A0}\nDer Bericht spricht über {$subject}.\nDie Zahlen zu {$subject} folgen später.";
        }
        $text = implode(self::PAGE_BREAK, $pages);

        $result = (new TextReflower())->reflowWithRemovedTexts($text);

        self::assertEquals((new TextReflower())->reflow($text), $result->document);
        self::assertSame([], $result->removedTexts);
    }

    public function testListsTheDocumentNumberOnThePdfPageOfTheTitle(): void
    {
        $title = 'Motion betreffend Schaffung einer Fachstelle für die Kultur';

        $result = (new TextReflower())->reflowWithRemovedTexts(self::PAGE_BREAK . $title . "\n23.5123.01\nText.");

        self::assertSame($title, $result->document->title);
        self::assertEquals([new RemovedText(2, '23.5123.01', RemovalReason::DocumentNumberUnderTheTitle)], $result->removedTexts);
    }

    public function testListsNothingWhenNothingIsRemoved(): void
    {
        $result = (new TextReflower())->reflowWithRemovedTexts("Der Satz endet hier." . self::PAGE_BREAK . "Ein neuer Satz beginnt.");

        self::assertSame([], $result->removedTexts);
    }

    public function testListsNothingForAnEmptyText(): void
    {
        $result = (new TextReflower())->reflowWithRemovedTexts(self::PAGE_BREAK);

        self::assertEquals((new TextReflower())->reflow(self::PAGE_BREAK), $result->document);
        self::assertSame([], $result->removedTexts);
    }

    public function testRemovesPageNumbersAtTheStartAndEndOfAPage(): void
    {
        $text = "Seite 1\nErste Seite Text.\n1" . self::PAGE_BREAK . "2\nZweite Seite Text.\nSeite 2 von 2";

        self::assertSame(['Erste Seite Text.', 'Zweite Seite Text.'], $this->reflowToTexts($text));
    }

    public function testRemovesRunningHeadersAndFootersOfLongerDocuments(): void
    {
        $pages = [];
        foreach ([1, 2, 3, 4] as $number) {
            $pages[] = "Grosser Rat Basel-Stadt\nInhalt der Seite $number ist ein Satz.\nVertraulich, Entwurf";
        }

        $texts = $this->reflowToTexts(implode(self::PAGE_BREAK, $pages));

        self::assertSame(['Inhalt der Seite 1 ist ein Satz.', 'Inhalt der Seite 2 ist ein Satz.', 'Inhalt der Seite 3 ist ein Satz.', 'Inhalt der Seite 4 ist ein Satz.'], $texts);
    }

    public function testKeepsRepeatedLinesInShortDocuments(): void
    {
        $text = "Vertraulich\nSeite eins.\nEnde" . self::PAGE_BREAK . "Vertraulich\nSeite zwei.\nEnde";

        $joined = implode(' ', $this->reflowToTexts($text));

        self::assertStringContainsString('Vertraulich', $joined);
    }

    public function testJoinsAParagraphThatContinuesOverAPageBreak(): void
    {
        $text = "Der Satz beginnt am Ende der ersten Seite und geht" . self::PAGE_BREAK . "auf der nächsten Seite weiter.";

        self::assertSame(['Der Satz beginnt am Ende der ersten Seite und geht auf der nächsten Seite weiter.'], $this->reflowToTexts($text));
    }

    public function testDoesNotJoinAfterASentenceEndOverAPageBreak(): void
    {
        $text = "Der Satz endet hier." . self::PAGE_BREAK . "Ein neuer Satz beginnt.";

        self::assertSame(['Der Satz endet hier.', 'Ein neuer Satz beginnt.'], $this->reflowToTexts($text));
    }

    public function testKeepsAMarkerLineThatIsFollowedByAnotherMarkerLineAsAParagraph(): void
    {
        $text = "Die Anträge lauten wie folgt.\n\n1.\n2.\nDer zweite Antrag wird angenommen.";

        self::assertSame(['Die Anträge lauten wie folgt.', '1.', '2. Der zweite Antrag wird angenommen.'], $this->reflowToTexts($text));
    }

    public function testPutsAMarkerLineAfterABlankLineBeforeTheNextTextLine(): void
    {
        $text = "Die Anträge lauten wie folgt.\n\n5.\n\nDer fünfte Antrag wird angenommen.";

        self::assertSame(['Die Anträge lauten wie folgt.', '5. Der fünfte Antrag wird angenommen.'], $this->reflowToTexts($text));
    }

    public function testPutsAMarkerLineAtThePageEndBeforeTheFirstTextLineOfTheNextPage(): void
    {
        $text = "Die Anträge lauten wie folgt.\n5." . self::PAGE_BREAK . "Text oben auf der nächsten Seite.";

        self::assertSame(['Die Anträge lauten wie folgt.', '5. Text oben auf der nächsten Seite.'], $this->reflowToTexts($text));
    }

    public function testDoesNotJoinTheItemOfAMarkerFromThePageBeforeToTheParagraphAboveIt(): void
    {
        $text = "Der Absatz hat zwei Zeilen und endet am Ende der\nersten Seite ohne einen Punkt\n-" . self::PAGE_BREAK . "weiter oben auf der nächsten Seite.";

        self::assertSame([
            'Der Absatz hat zwei Zeilen und endet am Ende der ersten Seite ohne einen Punkt',
            '- weiter oben auf der nächsten Seite.',
        ], $this->reflowToTexts($text));
    }

    public function testKeepsAMarkerLineAtTheEndOfTheLastPageAsAParagraph(): void
    {
        $text = "Die Anträge lauten wie folgt." . self::PAGE_BREAK . "Der erste Antrag wird angenommen.\n5.";

        self::assertSame(['Die Anträge lauten wie folgt.', 'Der erste Antrag wird angenommen.', '5.'], $this->reflowToTexts($text));
    }

    public function testAnItemWhoseMarkerStoodOnThePageBeforeIsNoHeading(): void
    {
        $blocks = (new TextReflower())->reflow("Die Anträge lauten wie folgt.\n5." . self::PAGE_BREAK . "Text oben\n\nDer Regierungsrat beantragt dem Grossen Rat die Abschreibung des Anzugs.")->blocks;

        self::assertSame('5. Text oben', $blocks[1]->text);
        self::assertSame(BlockKind::Paragraph, $blocks[1]->kind);
    }

    public function testALoneMarkerLineIsNoHeading(): void
    {
        $blocks = (new TextReflower())->reflow("Die Anträge lauten wie folgt.\n\n1)\n2)\nDer zweite Antrag wird vom Grossen Rat angenommen und überwiesen.")->blocks;

        self::assertEquals(new TextBlock(BlockKind::Paragraph, '1)'), $blocks[1]);
    }

    public function testDoesNotJoinALoneMarkerLineAtThePageTopToTheParagraphAboveIt(): void
    {
        $text = "Der Absatz hat zwei Zeilen und endet am Ende der\nersten Seite ohne einen Punkt" . self::PAGE_BREAK . "a)\nb)\nweiter oben auf der nächsten Seite.";

        self::assertSame([
            'Der Absatz hat zwei Zeilen und endet am Ende der ersten Seite ohne einen Punkt',
            'a)',
            'b) weiter oben auf der nächsten Seite.',
        ], $this->reflowToTexts($text));
    }

    public function testDoesNotJoinALoneDashAtThePageTopToTheParagraphAboveIt(): void
    {
        $text = "Der Absatz hat zwei Zeilen und endet am Ende der\nersten Seite ohne einen Punkt" . self::PAGE_BREAK . "-\n-\nweiter oben auf der nächsten Seite.";

        self::assertSame([
            'Der Absatz hat zwei Zeilen und endet am Ende der ersten Seite ohne einen Punkt',
            '-',
            '- weiter oben auf der nächsten Seite.',
        ], $this->reflowToTexts($text));
    }

    public function testAHeadingBeforeALoneMarkerLineStaysAHeading(): void
    {
        $blocks = (new TextReflower())->reflow("Anträge\n\n1.\n2.\nDer zweite Antrag wird vom Grossen Rat angenommen und überwiesen.")->blocks;

        self::assertEquals(new TextBlock(BlockKind::Heading, 'Anträge'), $blocks[0]);
    }

    public function testCarriesAMarkerLineOverAPageWithoutText(): void
    {
        // The middle page holds only two page numbers, which are removed before the paragraphs are built.
        $text = "Text eins.\n5." . self::PAGE_BREAK . "7\n8" . self::PAGE_BREAK . "Text oben.";

        self::assertSame(['Text eins.', '5. Text oben.'], $this->reflowToTexts($text));
    }

    public function testKeepsACarriedMarkerLineFollowedByAMarkerLineAtThePageTopAsAParagraph(): void
    {
        $text = "Die Anträge lauten wie folgt.\n5." . self::PAGE_BREAK . "6.\nDer sechste Antrag wird angenommen.";

        self::assertSame(['Die Anträge lauten wie folgt.', '5.', '6. Der sechste Antrag wird angenommen.'], $this->reflowToTexts($text));
    }

    public function testKeepsEachOfThreeMarkerLinesInARow(): void
    {
        $text = "Die Anträge lauten wie folgt.\n\n1.\n2.\n3.\nDer dritte Antrag wird angenommen.";

        self::assertSame(['Die Anträge lauten wie folgt.', '1.', '2.', '3. Der dritte Antrag wird angenommen.'], $this->reflowToTexts($text));
    }

    public function testMarksAShortLineWithoutSentenceEndAsAHeading(): void
    {
        $blocks = (new TextReflower())->reflow("Begründung\n\nDer Regierungsrat hat den Anzug geprüft und beantragt dem Grossen Rat die Abschreibung.\n")->blocks;

        self::assertEquals(new TextBlock(BlockKind::Heading, 'Begründung'), $blocks[0]);
        self::assertSame(BlockKind::Paragraph, $blocks[1]->kind);
    }

    public function testRecognisesATitleThatIsSeparatedFromItsNumberByABlankLine(): void
    {
        $text = (new TextReflower())->reflow("Anzug betreffend\nVeloparkplätze am Bahnhof\n\n12.3456.01\n\nDer Regierungsrat wird gebeten, Veloparkplätze zu prüfen und zu berichten.\n");

        self::assertSame('Anzug betreffend Veloparkplätze am Bahnhof', $text->title);
        self::assertCount(1, $text->blocks);
    }

    public function testDoesNotTakeABlockForTheTitleThatIsNotTheFirstOne(): void
    {
        $text = (new TextReflower())->reflow("Regierungsrat des Kantons Basel-Stadt\n\nAn den Grossen Rat\n\n26.5413.02\n\nDer Regierungsrat nimmt Stellung zur Interpellation und beantwortet die Fragen.\n");

        self::assertNull($text->title);
    }

    public function testRecognisesATitleThatDirectlyPrecedesItsNumber(): void
    {
        $text = (new TextReflower())->reflow("Anzug betreffend\nVeloparkplätze am Bahnhof\n12.3456.01\nDer Regierungsrat wird gebeten, Veloparkplätze zu prüfen und zu berichten.\n");

        self::assertSame('Anzug betreffend Veloparkplätze am Bahnhof', $text->title);
        self::assertCount(1, $text->blocks);
    }

    public function testGivesNothingForEmptyInput(): void
    {
        $text = (new TextReflower())->reflow("  \n\n" . self::PAGE_BREAK . " \n");

        self::assertNull($text->title);
        self::assertSame([], $text->blocks);
    }

    public function testReflowsGivenPagesWithTheStartPageOfEveryBlock(): void
    {
        $result = (new TextReflower())->reflowPages([
            18 => "Gutachten zur Frage der Kompetenz\n\nDer Kanton darf die Lohngleichheit regeln, wenn das\nBundesrecht",
            19 => "keine abschliessende Regelung trifft. Das ist hier\nder Fall.\n\nZweiter Abschnitt mit einem eigenen Satz, der hier endet.",
        ]);

        $blocks = $result->document->blocks;
        self::assertNull($result->document->title, 'pages inside a document give no title');
        self::assertSame([18, 18, 19], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $blocks));
        self::assertStringEndsWith('der Fall.', $blocks[1]->text, 'the paragraph runs over the page break and keeps its start page');
        self::assertNull($blocks[0]->printedPage);
    }

    public function testListsThePageNumbersOfGivenPagesOnTheirPdfPage(): void
    {
        $result = (new TextReflower())->reflowPages([
            20 => "3\nEin Satz auf der Seite, der hier zu Ende geht.\nNoch eine Zeile.",
            21 => "4\nWeiterer Text auf der nächsten Seite.\nUnd noch eine.",
        ]);

        self::assertEquals(
            [RemovedText::tryToList(20, '3', RemovalReason::PageNumber), RemovedText::tryToList(21, '4', RemovalReason::PageNumber)],
            $result->removedTexts,
        );
    }

    public function testListsTheRunningHeaderOfGivenPagesOnTheirPdfPages(): void
    {
        $result = (new TextReflower())->reflowPages([
            7 => "Protokoll der Sitzung\nDer Rat berät über die Schulen.\nEin zweiter Satz dazu.",
            8 => "Protokoll der Sitzung\nDer Rat berät über die Strassen.\nEin dritter Satz dazu.",
            9 => "Protokoll der Sitzung\nDer Rat berät über die Parks.\nEin vierter Satz dazu.",
        ]);

        self::assertEquals([
            RemovedText::tryToList(7, 'Protokoll der Sitzung', RemovalReason::RunningHeaderOrFooter),
            RemovedText::tryToList(8, 'Protokoll der Sitzung', RemovalReason::RunningHeaderOrFooter),
            RemovedText::tryToList(9, 'Protokoll der Sitzung', RemovalReason::RunningHeaderOrFooter),
        ], $result->removedTexts);
        self::assertSame([7, 8, 9], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $result->document->blocks));
    }

    public function testTakesNoTitleFromTheFirstGivenPage(): void
    {
        $result = (new TextReflower())->reflowPages([5 => Fixtures::text('motion-23.5123.01.txt')]);

        self::assertNull($result->document->title);
        self::assertStringStartsWith('Motion betreffend', $result->document->blocks[0]->text);
    }

    public function testGivesAnItemWhoseMarkerEndsAGivenPageThePageOfItsMarker(): void
    {
        $result = (new TextReflower())->reflowPages([
            3 => "Ein Satz, der auf dieser Seite zu Ende geht.\n\n5.",
            4 => "Der Text des fünften Punktes steht auf der nächsten Seite.",
        ]);

        $blocks = $result->document->blocks;
        self::assertStringStartsWith('5. Der Text', $blocks[1]->text);
        self::assertSame([3, 3], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $blocks));
    }

    public function testSkipsAGivenPageWithoutText(): void
    {
        $result = (new TextReflower())->reflowPages([7 => " \n\n", 8 => "Ein Satz auf der achten Seite."]);

        self::assertSame([8], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $result->document->blocks));
    }

    public function testGivesNothingForGivenPagesWithoutText(): void
    {
        $result = (new TextReflower())->reflowPages([]);

        self::assertSame([], $result->document->blocks);
        self::assertSame([], $result->removedTexts);
    }

    public function testTheWholeTextKeepsItsBlocksWithoutPages(): void
    {
        $document = (new TextReflower())->reflow("Ein Absatz." . self::PAGE_BREAK . "Noch ein Absatz.");

        self::assertSame([null, null], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $document->blocks));
    }

    /**
     * @return list<string>
     */
    private function reflowToTexts(string $raw): array
    {
        return array_map(static fn(TextBlock $block): string => $block->text, (new TextReflower())->reflow($raw)->blocks);
    }
}
