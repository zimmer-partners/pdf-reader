<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\DocumentCatalogue;
use PdfReader\Corpus\WordMeasureReport;
use PdfReader\Corpus\WordScore;
use PHPUnit\Framework\TestCase;

final class WordMeasureReportTest extends TestCase
{
    private string $catalogueFile;

    protected function setUp(): void
    {
        $this->catalogueFile = sys_get_temp_dir() . '/pdfreader-report-catalogue-' . bin2hex(random_bytes(4)) . '.tsv';
    }

    protected function tearDown(): void
    {
        @unlink($this->catalogueFile);
    }

    public function testRendersALinePerDocumentWithItsNumbersAndATotal(): void
    {
        $output = (new WordMeasureReport())->render(['doc' => $this->score('doc')], [], DocumentCatalogue::none(), []);

        $lines = explode("\n", $output);
        self::assertMatchesRegularExpression('/^document\s+path\s+words\s+lost\s+lost %\s+on purpose\s+with reason\s+split\s+surplus\s+worst step\s+1w\s+rep\s+acc\s+spc\s+hyp$/', $lines[0]);
        self::assertMatchesRegularExpression('/^doc\s+L\s+200\s+5\s+2\.5\s+10\s+0\s+1\s+2\s+VectorFigureStage 4\s+2\s+0\s+0\s+0\s+0$/', $lines[1]);
        self::assertMatchesRegularExpression('/^total \(1\)\s+200\s+5\s+2\.5\s+10\s+0\s+1\s+2\s+VectorFigureStage 4\s+2\s+0\s+0\s+0\s+0$/m', $output);
        self::assertStringContainsString("1 documents measured\n", $output);
    }

    public function testNumbersAreRightAlignedUnderTheirHeader(): void
    {
        $scores = ['a' => $this->score('a', ['words' => 9]), 'b' => $this->score('b', ['words' => 12345])];

        $lines = explode("\n", (new WordMeasureReport())->render($scores, [], DocumentCatalogue::none(), []));

        $end = strpos($lines[0], 'words') + strlen('words');
        self::assertSame('9', substr($lines[1], $end - 1, 1));
        self::assertSame('12345', substr($lines[2], $end - 5, 5));
    }

    public function testDocumentsAreSortedByKindThenIdAndSummedPerKind(): void
    {
        file_put_contents($this->catalogueFile, "z\tlaw\tde\na\tminutes\tfr\nm\tlaw\ten\n");
        $scores = ['a' => $this->score('a'), 'm' => $this->score('m', ['lost' => 7]), 'z' => $this->score('z', ['lost' => 3])];

        $output = (new WordMeasureReport())->render($scores, [], DocumentCatalogue::fromFile($this->catalogueFile), []);

        $ids = array_map(static fn(string $line): string => strtok($line, ' ') ?: '', array_slice(explode("\n", $output), 1, 3));
        self::assertSame(['m', 'z', 'a'], $ids);
        self::assertMatchesRegularExpression('/^m\s+law\s+L\s+200\s+7/m', $output);
        self::assertMatchesRegularExpression('/^law \(2\)\s+400\s+10\s+2\.5\s/m', $output);
        self::assertMatchesRegularExpression('/^minutes \(1\)\s+200\s+5\s/m', $output);
        self::assertMatchesRegularExpression('/^total \(3\)\s+600\s+15\s+2\.5\s/m', $output);
    }

    public function testADocumentOutOfScopeIsSummedApartFromItsKindAndTheTotal(): void
    {
        file_put_contents($this->catalogueFile, "m\tlaw\ten\tA law\nz\tlaw\tar\tA law in Arabic\tout\na\tminutes\tfr\n");
        $scores = ['a' => $this->score('a'), 'm' => $this->score('m', ['lost' => 7]), 'z' => $this->score('z', ['lost' => 90, 'lossWithReason' => ['rotated' => 4]])];

        $output = (new WordMeasureReport())->render($scores, [], DocumentCatalogue::fromFile($this->catalogueFile), []);

        self::assertMatchesRegularExpression('/^z\s+law, out of scope\s+L\s+200\s+90/m', $output);
        self::assertMatchesRegularExpression('/^m\s+law\s+L\s+200\s+7/m', $output);
        self::assertStringContainsString('out of scope (n): ', $output);
        self::assertMatchesRegularExpression('/^law \(1\)\s+200\s+7\s/m', $output);
        self::assertMatchesRegularExpression('/^total \(2\)\s+400\s+12\s/m', $output);
        self::assertMatchesRegularExpression('/^out of scope \(1\)\s+200\s+90\s+45\.0\s+10\s+4\s/m', $output);
        self::assertStringNotContainsString('loss with a reason:', $output);
    }

    public function testTheSumsNameTheStepThatLosesMostOverTheirDocuments(): void
    {
        $readingLoses = [['name' => 'reading', 'lost' => 6, 'surplus' => 0], ['name' => 'VectorFigureStage', 'lost' => 4, 'surplus' => 0]];
        $figuresLose = [['name' => 'reading', 'lost' => 0, 'surplus' => 0], ['name' => 'VectorFigureStage', 'lost' => 5, 'surplus' => 0]];
        $scores = ['a' => $this->score('a', ['steps' => $readingLoses]), 'b' => $this->score('b', ['steps' => $figuresLose])];

        $output = (new WordMeasureReport())->render($scores, [], DocumentCatalogue::none(), []);

        self::assertMatchesRegularExpression('/^total \(2\).*VectorFigureStage 9\s/m', $output);
    }

    public function testADocumentThatLosesNothingEndToEndHasNoWorstStepAndAddsNoneToTheSums(): void
    {
        // A step can lose a word that a later step brings back; with nothing lost in the end no step is to blame.
        $comesBack = [['name' => 'reading', 'lost' => 26, 'surplus' => 0], ['name' => 'ParagraphBuilder', 'lost' => 0, 'surplus' => 26]];
        $loses = [['name' => 'reading', 'lost' => 0, 'surplus' => 0], ['name' => 'VectorFigureStage', 'lost' => 5, 'surplus' => 0]];
        $scores = ['a' => $this->score('a', ['lost' => 0, 'steps' => $comesBack]), 'b' => $this->score('b', ['steps' => $loses])];

        $output = (new WordMeasureReport())->render($scores, [], DocumentCatalogue::none(), []);

        self::assertMatchesRegularExpression('/^a\s+L\s+200\s+0\s+0\.0\s+10\s+0\s+1\s+2\s+-\s/m', $output);
        self::assertMatchesRegularExpression('/^total \(2\).*VectorFigureStage 5\s/m', $output);
    }

    public function testAMissingIntlExtensionIsNamedOnceAndALoadedOneNotAtAll(): void
    {
        self::assertSame("word measure skipped: the PHP extension intl is missing (every words file of this run names that error)\n", WordMeasureReport::noticeOfAMissingExtension(false));
        self::assertNull(WordMeasureReport::noticeOfAMissingExtension(true));
    }

    public function testTheLegendSaysWhenThePlainPathIsTaken(): void
    {
        $output = (new WordMeasureReport())->render(['a' => $this->score('a')], [], DocumentCatalogue::none(), []);

        self::assertStringContainsString('P plain text path (the layout had too little text or could not be structured)', $output);
    }

    public function testTheFailureOfPdftotextIsNamedOnOneLine(): void
    {
        self::assertSame(
            'pdftotext failed: Syntax Error: broken xref; fetch does not try it again until textFailed is deleted from its meta.json',
            WordMeasureReport::reasonOfAFailedText("  Syntax Error:\n\t broken xref \n"),
        );
    }

    public function testListsTheDocumentsNotMeasuredUnavailableSkippedAndNotTraced(): void
    {
        $scores = ['a' => $this->score('a', ['stagesTraced' => false])];

        $notMeasured = ['b' => WordMeasureReport::NO_TEXT_OF_PDFTOTEXT, 'c' => WordMeasureReport::NO_TEXT_OF_PDFTOTEXT, 'f' => WordMeasureReport::NO_WORD_MEASURE];

        $output = (new WordMeasureReport())->render($scores, $notMeasured, DocumentCatalogue::none(), ['d'], ['e']);

        self::assertStringContainsString("not measured (no text of pdftotext; run fetch): b, c\n", $output);
        self::assertStringContainsString("not measured (no word measure in this snapshot: written by an older worker or a project worker without the measure): f\n", $output);
        self::assertStringContainsString("unavailable (not loaded or not recorded): d\n", $output);
        self::assertStringContainsString("skipped (more pages than the page limit): e\n", $output);
        self::assertStringContainsString("stages not traced (the steps are reading and end only): a\n", $output);
    }

    public function testAFailedMeasureIsListedWithItsErrorAndHasNoRowAndNoShareOfTheSums(): void
    {
        $failed = WordScore::fromJson('broken', '{"path": "failed", "error": "RuntimeException: The word measure needs the PHP extension intl."}');
        self::assertNotNull($failed);

        $output = (new WordMeasureReport())->render(['a' => $this->score('a'), 'broken' => $failed], [], DocumentCatalogue::none(), []);

        self::assertStringContainsString("measure failed: broken (RuntimeException: The word measure needs the PHP extension intl.)\n", $output);
        self::assertDoesNotMatchRegularExpression('/^broken\s/m', $output);
        self::assertMatchesRegularExpression('/^total \(1\)\s+200\s+5\s/m', $output);
        self::assertStringContainsString("1 documents measured\n", $output);
    }

    public function testADocumentWithoutTextShowsNoNumbersAndHasNoShareOfTheSums(): void
    {
        $scores = ['a' => $this->score('a'), 'scan' => $this->score('scan', ['path' => 'no-text', 'words' => 2, 'lost' => 2])];

        $output = (new WordMeasureReport())->render($scores, [], DocumentCatalogue::none(), []);

        self::assertMatchesRegularExpression('/^scan\s+-\s+-\s+-\s+-\s+-\s+-\s+-\s+-\s+-\s+-\s+-\s+-\s+-\s+-$/m', $output);
        self::assertMatchesRegularExpression('/^total \(1\)\s+200\s+5\s/m', $output);
        self::assertStringContainsString("1 documents measured\n", $output);
        self::assertStringContainsString("no text (no numbers): scan\n", $output);
    }

    public function testAComparisonLeavesDocumentsThatCannotBeComparedOutOfTheTotal(): void
    {
        $base = ['a' => $this->score('a'), 'b' => $this->score('b'), 'c' => $this->score('c')];
        $head = ['a' => $this->score('a', ['lost' => 9]), 'b' => $this->score('b', ['lost' => 50, 'stagesTraced' => false]), 'c' => $this->score('c', ['lost' => 70, 'path' => 'plain'])];

        $output = (new WordMeasureReport())->renderComparison('one', 'two', $base, $head);

        self::assertStringContainsString('total of 1 documents: lost 5 -> 9,', $output);
        self::assertStringContainsString('b  not compared (stages not traced)', $output);
        self::assertStringContainsString('c  path layout -> plain', $output);
        self::assertStringContainsString('2 documents not compared (path changed, stages not traced, no text or measure failed)', $output);
        self::assertStringContainsString('0 of 1 documents unchanged', $output);
    }

    public function testExplainsTheColumnsAndTheKnownBlurOfTheMeasure(): void
    {
        $output = (new WordMeasureReport())->render(['a' => $this->score('a')], [], DocumentCatalogue::none(), []);

        self::assertStringContainsString('1w single-word paragraphs', $output);
        self::assertStringContainsString('drawn twice', $output);
        self::assertStringContainsString('pdftotext cuts some words differently', $output);
        self::assertStringContainsString('can hide a loss of the same word', $output);
        self::assertStringContainsString('TableOfContentsDetector', $output);
        self::assertStringContainsString('Steps compare each state with the one before it page by page', $output);
        self::assertStringContainsString('A loss at ParagraphBuilder can be an artefact of the matching', $output);
        self::assertStringContainsString('repeated-page-lines needs the page of every block and is always 0 for git states before 4.0.0', $output);
    }

    public function testAComparisonListsOnlyTheDocumentsThatChangeAndATotal(): void
    {
        $base = ['a' => $this->score('a'), 'b' => $this->score('b'), 'gone' => $this->score('gone')];
        $head = ['a' => $this->score('a', ['lost' => 9, 'split' => 3]), 'b' => $this->score('b')];

        $output = (new WordMeasureReport())->renderComparison('one', 'two', $base, $head);

        self::assertStringContainsString('a  lost 5 -> 9  split 1 -> 3', $output);
        self::assertStringNotContainsString("\nb ", $output);
        self::assertStringContainsString('total of 2 documents: lost 10 -> 14, on purpose 20 -> 20, with reason 0 -> 0, split 2 -> 4, surplus 4 -> 4', $output);
        self::assertStringContainsString('1 of 2 documents unchanged', $output);
        self::assertStringContainsString('measured in one snapshot only: gone', $output);
    }

    public function testAComparisonNamesAChangedFormByItsAbbreviation(): void
    {
        $forms = ['single-word-paragraphs' => ['count' => 5, 'places' => []]];

        $output = (new WordMeasureReport())->renderComparison('one', 'two', ['a' => $this->score('a')], ['a' => $this->score('a', ['forms' => $forms])]);

        self::assertStringContainsString('a  1w 2 -> 5', $output);
    }

    public function testADocumentShowsItsNumbersStepsPagesAndForms(): void
    {
        $output = (new WordMeasureReport())->renderDocument($this->score('doc'));

        self::assertStringContainsString('doc: layout path', $output);
        self::assertMatchesRegularExpression('/^lost\s+5\s+\(2\.5 %\)$/m', $output);
        self::assertMatchesRegularExpression('/^\s+PageNumberRemover\s+10\s+0\s+on purpose$/m', $output);
        self::assertMatchesRegularExpression('/^\s+VectorFigureStage\s+4\s+0$/m', $output);
        self::assertMatchesRegularExpression('/^\s+3\s+4\s+2024×3 Lohn$/m', $output);
        self::assertMatchesRegularExpression('/^\s+7\s+1\s+Stufe$/m', $output);
        self::assertStringContainsString('single-word-paragraphs: 2', $output);
        self::assertStringContainsString('page 4: Annexe', $output);
    }

    public function testADocumentShowsTheTenPagesThatLoseMostInTheOrderOfTheirLoss(): void
    {
        $counts = [];

        foreach (range(1, 12) as $page) {
            $counts[(string) $page] = $page;
        }

        $output = (new WordMeasureReport())->renderDocument($this->score('doc', ['lostCountByPage' => $counts, 'lostByPage' => ['12' => ['Lohn' => 12]]]));

        preg_match_all('/^\s+(\d+)\s+(\d+)(?:\s+(.*))?$/m', substr($output, (int) strpos($output, 'pages')), $matches);
        self::assertSame(['12', '11', '10', '9', '8', '7', '6', '5', '4', '3'], array_slice($matches[1], 0, 10));
        self::assertStringContainsString('12 pages lose words', $output);
        self::assertMatchesRegularExpression('/^\s+11\s+11\s+\(words not listed\)$/m', $output);
    }

    public function testAListedDocumentShowsItsLossWithAReasonInAColumnTheSumsAndALinePerReason(): void
    {
        $scores = [
            'a' => $this->score('a', ['listed' => true, 'lossWithReason' => ['text-of-a-graphic' => 4, 'rotated' => 1]]),
            'b' => $this->score('b', ['listed' => true, 'lossWithReason' => ['rotated' => 2]]),
        ];

        $output = (new WordMeasureReport())->render($scores, [], DocumentCatalogue::none(), []);

        self::assertMatchesRegularExpression('/^a\s+L\s+200\s+5\s+2\.5\s+10\s+5\s+1\s+2\s/m', $output);
        self::assertMatchesRegularExpression('/^total \(2\)\s+400\s+10\s+2\.5\s+20\s+7\s+2\s+4\s/m', $output);
        self::assertStringContainsString("\nloss with a reason: rotated 3, text-of-a-graphic 4\n", $output);
        self::assertStringContainsString('with reason: text the library lists as dropped with a known reason', $output);
    }

    public function testTheLossWithAReasonIsRightAlignedAndTheWorstStepLeftAligned(): void
    {
        $output = (new WordMeasureReport())->render(['doc' => $this->score('doc', ['listed' => true, 'lossWithReason' => ['rotated' => 5]])], [], DocumentCatalogue::none(), []);

        $lines = explode("\n", $output);
        self::assertSame('document   path  words  lost  lost %  on purpose  with reason  split  surplus  worst step            1w  rep  acc  spc  hyp', $lines[0]);
        self::assertSame('doc        L       200     5     2.5          10            5      1        2  PageNumberRemover 10   2    0    0    0    0', $lines[1]);
    }

    public function testWithoutALossWithAReasonThereIsNoLineOfReasons(): void
    {
        $output = (new WordMeasureReport())->render(['a' => $this->score('a')], [], DocumentCatalogue::none(), []);

        self::assertStringNotContainsString('loss with a reason:', $output);
    }

    public function testTheSumsOfListedDocumentsCanNameThePageNumberRemoverAsTheWorstStep(): void
    {
        $output = (new WordMeasureReport())->render(['a' => $this->score('a', ['listed' => true])], [], DocumentCatalogue::none(), []);

        self::assertMatchesRegularExpression('/^total \(1\).*PageNumberRemover 10\s/m', $output);
    }

    public function testAListedDocumentShowsItsLossWithAReasonPerReasonAndTheEntriesOfEachStep(): void
    {
        $steps = [
            ['name' => 'reading', 'lost' => 1, 'surplus' => 0, 'onPurpose' => 3, 'withReason' => 2],
            ['name' => 'PageNumberRemover', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 10, 'withReason' => 0],
        ];

        $output = (new WordMeasureReport())->renderDocument($this->score('doc', ['listed' => true, 'steps' => $steps, 'lossWithReason' => ['rotated' => 2, 'text-of-a-graphic' => 4]]));

        self::assertMatchesRegularExpression('/^with reason\s+6\s+\(text the library lists as dropped with a known reason\)$/m', $output);
        self::assertMatchesRegularExpression('/^\s+rotated\s+2$/m', $output);
        self::assertMatchesRegularExpression('/^\s+text-of-a-graphic\s+4$/m', $output);
        self::assertMatchesRegularExpression('/^\s+step\s+lost\s+surplus\s+on purpose\s+with reason$/m', $output);
        self::assertMatchesRegularExpression('/^\s+reading\s+1\s+0\s+3\s+2$/m', $output);
        self::assertMatchesRegularExpression('/^\s+PageNumberRemover\s+0\s+0\s+10\s+0$/m', $output);
    }

    public function testAComparisonListsAChangeOfTheLossWithAReason(): void
    {
        $head = ['a' => $this->score('a', ['listed' => true, 'lost' => 2, 'lossWithReason' => ['rotated' => 3]])];

        $output = (new WordMeasureReport())->renderComparison('one', 'two', ['a' => $this->score('a')], $head);

        self::assertStringContainsString('a  lost 5 -> 2  with reason 0 -> 3', $output);
        self::assertStringContainsString('total of 1 documents: lost 5 -> 2, on purpose 10 -> 10, with reason 0 -> 3,', $output);
    }

    public function testADocumentWhoseMeasureFailedShowsItsError(): void
    {
        $failed = WordScore::fromJson('doc', '{"path": "failed", "error": "RuntimeException: boom"}');
        self::assertNotNull($failed);

        self::assertSame("doc: measure failed (RuntimeException: boom)\n", (new WordMeasureReport())->renderDocument($failed));
    }

    public function testADocumentThatLosesNothingSaysSo(): void
    {
        $output = (new WordMeasureReport())->renderDocument($this->score('doc', ['lost' => 0, 'lostCountByPage' => [], 'lostByPage' => []]));

        self::assertStringContainsString('no page loses words', $output);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function score(string $id, array $changes = []): WordScore
    {
        $score = WordScore::fromJson($id, WordScoreTest::json($changes));
        self::assertNotNull($score);

        return $score;
    }
}
