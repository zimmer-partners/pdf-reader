<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed comparison of the tables of today with what the stage of the drawn grids would make of the same grids: per
 * stage of today the shapes and the half tables, per stage the judged tables that either reading has right, and a list of
 * the grids that would change or that a reader judged and one of the readings has wrong.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TouchedGridReport
{
    private const string LEFT = 'left by the rule';
    private const string HALF = 'half a table';
    private const string LEFT_HALF = 'left, half a table';
    private const string SAME_SHAPE = 'same shape';
    private const string OTHER_SHAPE = 'other shape';
    private const string OTHER_WORDS = 'same shape, other words';

    private const string BOTH_RIGHT = 'both right';
    private const string ONLY_TODAY_RIGHT = 'only today right';
    private const string ONLY_NEW_RIGHT = 'only new right';
    private const string BOTH_WRONG = 'both wrong';
    private const string LEFT_RIGHT_TODAY = 'left, right today';
    private const string LEFT_WRONG_TODAY = 'left, wrong today';

    private const array READINGS = [self::SAME_SHAPE, self::OTHER_WORDS, self::OTHER_SHAPE, self::HALF, self::LEFT, self::LEFT_HALF];
    private const array JUDGEMENTS = [self::BOTH_RIGHT, self::ONLY_TODAY_RIGHT, self::ONLY_NEW_RIGHT, self::BOTH_WRONG, self::LEFT_RIGHT_TODAY, self::LEFT_WRONG_TODAY];

    /** What the list leaves out when no reader judged the grid otherwise: nothing would change. */
    private const array READINGS_WITHOUT_A_CHANGE = [self::SAME_SHAPE, self::LEFT];

    private const array LIST_HEADER = ['document', 'page', 'box', 'verdict', 'stage', 'reference', 'today', 'new', 'reading', 'judgement', 'words only new/today'];
    private const string LIST_TITLE = 'grids to look at';
    private const string ALL_TITLE = 'grids that a table of today touches';
    private const string JUDGED_TITLE = 'judged tables among them';
    private const string ALL = 'all';
    private const string NONE = '-';

    /**
     * @param list<TouchedGrid> $grids
     */
    public function render(array $grids): string
    {
        $judged = array_values(array_filter($grids, static fn(TouchedGrid $grid): bool => $grid->isJudgedTable()));

        return $this->listGridsToLookAt($grids)
            . $this->countPerStage(self::ALL_TITLE, self::READINGS, $grids, $this->describeReading(...))
            . $this->countPerStage(self::JUDGED_TITLE, self::JUDGEMENTS, $judged, $this->describeJudgement(...));
    }

    private function describeReading(TouchedGrid $grid): string
    {
        return match (true) {
            $grid->wouldBe === null => $grid->isHalfATable ? self::LEFT_HALF : self::LEFT,
            $grid->isHalfATable => self::HALF,
            !$grid->wouldHaveSameShape() => self::OTHER_SHAPE,
            default => $grid->wouldBe['sameWords'] ? self::SAME_SHAPE : self::OTHER_WORDS,
        };
    }

    private function describeJudgement(TouchedGrid $grid): string
    {
        if ($grid->wouldBe === null) {
            return $grid->isRightToday() ? self::LEFT_RIGHT_TODAY : self::LEFT_WRONG_TODAY;
        }

        return $grid->isRightToday()
            ? ($grid->wouldBeRight() ? self::BOTH_RIGHT : self::ONLY_TODAY_RIGHT)
            : ($grid->wouldBeRight() ? self::ONLY_NEW_RIGHT : self::BOTH_WRONG);
    }

    /**
     * @param list<TouchedGrid> $grids
     */
    private function listGridsToLookAt(array $grids): string
    {
        $rows = [];

        foreach ($grids as $grid) {
            $reading = $this->describeReading($grid);
            $judgement = $grid->isJudgedTable() ? $this->describeJudgement($grid) : self::NONE;

            if (!in_array($reading, self::READINGS_WITHOUT_A_CHANGE, true) || !in_array($judgement, [self::NONE, self::BOTH_RIGHT], true)) {
                $rows[] = [...$this->describeGrid($grid), $reading, $judgement, $this->countOtherWords($grid)];
            }
        }

        return $rows === [] ? '' : self::LIST_TITLE . ":\n" . AlignedLines::of([self::LIST_HEADER, ...$rows]);
    }

    /**
     * @return list<string> the cells of the list up to the new reading
     */
    private function describeGrid(TouchedGrid $grid): array
    {
        return [
            $grid->documentId,
            (string) $grid->pdfPage,
            implode(' ', $grid->boxInPoints),
            $grid->reference->verdict ?? self::NONE,
            $grid->tableOfToday['stage'],
            $grid->reference === null ? self::NONE : $this->describeSize($grid->reference->rows, $grid->reference->columns),
            $this->describeSize($grid->tableOfToday['rows'], $grid->tableOfToday['columns']),
            $grid->wouldBe === null ? (string) $grid->refusal : $this->describeSize($grid->wouldBe['rows'], $grid->wouldBe['columns']),
        ];
    }

    private function describeSize(?int $rows, ?int $columns): string
    {
        return ($rows ?? self::NONE) . 'x' . ($columns ?? self::NONE);
    }

    private function countOtherWords(TouchedGrid $grid): string
    {
        return $grid->wouldBe === null ? self::NONE : count($grid->wouldBe['wordsOnlyInTheGrid']) . '/' . count($grid->wouldBe['wordsOnlyInTheTables']);
    }

    /**
     * @param list<string>                  $names    of the columns: what $describe can say
     * @param list<TouchedGrid>             $grids
     * @param \Closure(TouchedGrid): string $describe
     */
    private function countPerStage(string $title, array $names, array $grids, \Closure $describe): string
    {
        $gridsByStage = [];

        foreach ($grids as $grid) {
            $gridsByStage[$grid->tableOfToday['stage']][] = $grid;
        }

        ksort($gridsByStage);
        $rows = [['stage', 'grids', ...$names]];

        foreach ([...$gridsByStage, self::ALL => $grids] as $stage => $gridsOfTheStage) {
            $counts = array_count_values(array_map($describe, $gridsOfTheStage));
            $rows[] = [$stage, (string) count($gridsOfTheStage), ...array_map(static fn(string $name): string => (string) ($counts[$name] ?? 0), $names)];
        }

        return $title . ":\n" . AlignedLines::of($rows);
    }
}
