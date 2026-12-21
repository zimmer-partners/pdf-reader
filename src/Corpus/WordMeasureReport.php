<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed word measure (`bin/corpus words`): a line per document of a snapshot with sums per kind and in total, the
 * documents that changed between two snapshots, or one document with its steps, pages and suspicious forms.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class WordMeasureReport
{
    /** Why a document is not measured: the store has no text of pdftotext for it. */
    public const NO_TEXT_OF_PDFTOTEXT = 'no text of pdftotext; run fetch';

    /** Why a document is not measured: the store has its text, but the snapshot has no readable words file. */
    public const NO_WORD_MEASURE = 'no word measure in this snapshot: written by an older worker or a project worker without the measure';

    /**
     * Why a document is not measured: pdftotext failed for it when it was recorded (`textFailed` of its `meta.json`),
     * and `fetch` does not try such a document again by itself. The message is put on one line.
     */
    public static function reasonOfAFailedText(string $failure): string
    {
        $oneLine = (string) preg_replace('/\s+/', ' ', trim($failure));

        return sprintf('pdftotext failed: %s; fetch does not try it again until textFailed is deleted from its meta.json', $oneLine);
    }

    /** Why a document is not measured: the snapshot has its words file, but it holds no readable word measure. */
    public static function reasonOfAnUnreadableWordsFile(string $fileName): string
    {
        return sprintf('words file unreadable: %s is no readable word measure', $fileName);
    }

    private const COLUMN_SEPARATOR = '  ';
    private const ARROW = ' -> ';
    private const NONE = '-';
    private const MAX_PAGES_SHOWN = 10;
    private const OUT_OF_SCOPE_MARK = ', out of scope';
    private const PATH_LETTERS = [WordsJsonFormatter::PATH_LAYOUT => 'L', WordsJsonFormatter::PATH_PLAIN => 'P', WordsJsonFormatter::PATH_NO_TEXT => '-'];

    /** words, lost, lost %, on purpose, with reason, split, surplus, worst step and the five forms. */
    private const NUMBER_COLUMNS_AFTER_THE_PATH = 13;

    /** The columns of numbers after the path that come before the worst step: words to surplus. */
    private const NUMBERS_BEFORE_THE_WORST_STEP = 7;

    /** The suspicious forms in the order of SuspiciousForms::all(), with their column header. */
    private const FORM_ABBREVIATIONS = [
        'single-word-paragraphs' => '1w',
        'repeated-page-lines' => 'rep',
        'loose-accents' => 'acc',
        'spaced-letters' => 'spc',
        'hyphen-ended-headings' => 'hyp',
    ];

    private const LEGEND = "path: L layout, P plain text path (the layout had too little text or could not be structured), - no text.\n"
        . "words: the words of pdftotext; lost: those the document does not hold (without those removed on purpose), lost % of the words;\n"
        . "on purpose: text the library lists as removed rightly (page numbers, running headers, second copies, ...);\n"
        . "  for git states without the list, the words that PageNumberRemover removes;\n"
        . "with reason: text the library lists as dropped with a known reason (rotated, too small, text of a graphic, footnote markers of a heading);\n"
        . "split: words the document holds cut into pieces (two or three parts, or single letters of a spaced word);\n"
        . "surplus: words the document holds more often than pdftotext; worst step: the step that loses the most words, with their number
(a step compares its state with the one before it, so its number can differ from lost; `end` is the finished document,
on the plain path the whole reflow of the text of pdftotext).\n"
        . "out of scope (n): the documents the catalogue marks as not covered by the library (a script other than Latin); they are in no row of a kind, not in the total and not in the line of the loss with a reason.\n"
        . "Suspicious forms: 1w single-word paragraphs, rep repeated page lines, acc loose accents, spc spaced letters, hyp headings ending in a hyphen.\n";

    private const KNOWN_BLUR = "Known blur of the measure: for git states without the list of removed text, text that the reading drops on purpose (drawn twice, a tab cut off by the page edge, rotated text) shows as lost at `reading`.\n"
        . "pdftotext cuts some words differently, most of which the reconciliation absorbs.\n"
        . "A word that the output holds more often than the PDF's text can hide a loss of the same word elsewhere in the document.\n"
        . "For git states without the list, page numbers of contents entries are dropped by design and show as lost at `TableOfContentsDetector`.\n"
        . "For a listed git state whose stages could not be traced, only the reader's list is known: what the stages remove counts as lost.\n"
        . "Steps compare each state with the one before it page by page; a word that one step loses can come back in a later one, so the steps need not add up to lost.\n"
        . "A loss at ParagraphBuilder can be an artefact of the matching: the pieces of a word hyphenated at a line end, joined inside a block over two or more page breaks.\n"
        . "The form repeated-page-lines needs the page of every block and is always 0 for git states before 4.0.0.\n";

    /**
     * The one line that `run` prints before the worker starts when the word measure cannot work, null when it can. The
     * worker runs with the same PHP, so the extensions of this process are those of the worker.
     */
    public static function noticeOfAMissingExtension(bool $isIntlLoaded): ?string
    {
        return $isIntlLoaded ? null : "word measure skipped: the PHP extension intl is missing (every words file of this run names that error)\n";
    }

    /**
     * @param array<array-key, WordScore> $scores      the measured documents
     * @param array<string, string>       $notMeasured documents of the snapshot without a word measure => why
     * @param list<string>                $unavailable documents of the manifest that are not recorded
     * @param list<string>                $skipped     documents of the manifest skipped for having too many pages
     */
    public function render(array $scores, array $notMeasured, DocumentCatalogue $catalogue, array $unavailable, array $skipped = []): string
    {
        $sorted = $this->sortByKindThenId(array_filter($scores, static fn(WordScore $score): bool => $score->path !== WordsJsonFormatter::PATH_FAILED), $catalogue);
        $withNumbers = array_values(array_filter($sorted, static fn(WordScore $score): bool => $score->hasNumbers()));
        $outOfScope = array_values(array_filter($withNumbers, static fn(WordScore $score): bool => $catalogue->isOutOfScope($score->id)));
        $inScope = array_values(array_filter($withNumbers, static fn(WordScore $score): bool => !$catalogue->isOutOfScope($score->id)));
        $withKind = $catalogue->hasKinds();
        $header = $this->tableHeader($withKind);
        $documentRows = array_map(fn(WordScore $score): array => $this->documentRow($score, $catalogue, $withKind), $sorted);
        $sumRows = $this->sumRows($inScope, $outOfScope, $catalogue, $withKind);
        $widths = $this->columnWidths([$header, ...$documentRows, ...$sumRows]);
        $rightAligned = $this->rightAlignedColumns($withKind);

        return $this->alignedLines([$header, ...$documentRows], $widths, $rightAligned)
            . "\n" . $this->alignedLines($sumRows, $widths, $rightAligned)
            . $this->lineOfTheLossWithAReason($inScope)
            . "\n" . self::LEGEND
            . "\n" . $this->listsOfDocuments($scores, $notMeasured, $unavailable, $skipped)
            . "\n" . self::KNOWN_BLUR;
    }

    /**
     * Only documents whose numbers can be compared (WordGuardrail::reasonWhyNotComparable) are counted and summed; the
     * others are named with their reason.
     *
     * @param array<array-key, WordScore> $base the scores of the first snapshot
     * @param array<array-key, WordScore> $head the scores of the second snapshot
     */
    public function renderComparison(string $baseName, string $headName, array $base, array $head): string
    {
        $baseById = $this->byId($base);
        $headById = $this->byId($head);
        $common = array_values(array_intersect(array_keys($baseById), array_keys($headById)));
        $width = $common === [] ? 0 : max(array_map(strlen(...), $common));
        $text = sprintf("word measure %s -> %s\n", $baseName, $headName);
        $comparable = [];

        foreach ($common as $id) {
            $reason = WordGuardrail::reasonWhyNotComparable($baseById[$id], $headById[$id]);
            $changes = $this->changesOf($baseById[$id], $headById[$id]);

            if ($reason === null) {
                $comparable[] = $id;
            } elseif ($reason !== WordGuardrail::REASON_PATH_CHANGED) {
                $changes = [sprintf('not compared (%s)', $reason)];
            }

            if ($changes !== []) {
                $text .= str_pad($id, $width) . self::COLUMN_SEPARATOR . implode(self::COLUMN_SEPARATOR, $changes) . "\n";
            }
        }

        $unchanged = count(array_filter($comparable, fn(string $id): bool => $this->changesOf($baseById[$id], $headById[$id]) === []));
        $onlyOne = array_values(array_diff(array_keys($baseById + $headById), $common));
        $text .= $this->totalOfComparison($comparable, $baseById, $headById);
        $text .= sprintf("%d of %d documents unchanged\n", $unchanged, count($comparable));

        if (count($common) > count($comparable)) {
            $text .= sprintf("%d documents not compared (path changed, stages not traced, no text or measure failed)\n", count($common) - count($comparable));
        }

        return $onlyOne === [] ? $text : $text . 'measured in one snapshot only: ' . implode(', ', $onlyOne) . "\n";
    }

    public function renderDocument(WordScore $score): string
    {
        if ($score->path === WordsJsonFormatter::PATH_FAILED) {
            return sprintf("%s: measure failed (%s)\n", $score->id, $score->error ?? '');
        }

        return $this->documentNumbers($score)
            . "\n" . $this->documentSteps($score)
            . "\n" . $this->documentPages($score)
            . "\n" . $this->documentForms($score);
    }

    /**
     * @param array<array-key, WordScore> $scores
     *
     * @return list<WordScore>
     */
    private function sortByKindThenId(array $scores, DocumentCatalogue $catalogue): array
    {
        $sorted = array_values($scores);
        // A document the catalogue does not know goes last ("~" sorts after the letters of the kinds).
        $kindOf = static fn(WordScore $score): string => $catalogue->kindOf($score->id) ?? '~';
        usort($sorted, static fn(WordScore $a, WordScore $b): int => [$kindOf($a), $a->id] <=> [$kindOf($b), $b->id]);

        return $sorted;
    }

    /**
     * @return list<string>
     */
    private function tableHeader(bool $withKind): array
    {
        $kind = $withKind ? ['kind'] : [];

        return ['document', ...$kind, 'path', 'words', 'lost', 'lost %', 'on purpose', 'with reason', 'split', 'surplus', 'worst step', ...array_values(self::FORM_ABBREVIATIONS)];
    }

    /**
     * @return array<int, true> the columns of numbers
     */
    private function rightAlignedColumns(bool $withKind): array
    {
        $first = $withKind ? 3 : 2;
        $worstStep = $first + self::NUMBERS_BEFORE_THE_WORST_STEP;
        $numbers = [...range($first, $worstStep - 1), ...range($worstStep + 1, $first + self::NUMBER_COLUMNS_AFTER_THE_PATH - 1)];

        return array_fill_keys($numbers, true);
    }

    /**
     * @return list<string>
     */
    private function documentRow(WordScore $score, DocumentCatalogue $catalogue, bool $withKind): array
    {
        $kind = $withKind ? [$this->kindCell($score->id, $catalogue)] : [];
        $path = self::PATH_LETTERS[$score->path] ?? $score->path;

        if (!$score->hasNumbers()) {
            return [$score->id, ...$kind, $path, ...array_fill(0, self::NUMBER_COLUMNS_AFTER_THE_PATH, self::NONE)];
        }

        $formCounts = array_map(static fn(string $name): int => $score->formCount($name), array_keys(self::FORM_ABBREVIATIONS));

        $numbers = [(string) $score->words, (string) $score->lost, $this->formatPercent($score->lostShare()), (string) $score->onPurpose, (string) $score->lossWithReasonTotal(), (string) $score->split, (string) $score->surplus];

        return [$score->id, ...$kind, $path, ...$numbers, $this->worstStepOf([$score]), ...array_map('strval', $formCounts)];
    }

    private function kindCell(string $id, DocumentCatalogue $catalogue): string
    {
        $kind = $catalogue->kindOf($id) ?? self::NONE;

        return $catalogue->isOutOfScope($id) ? $kind . self::OUT_OF_SCOPE_MARK : $kind;
    }

    /**
     * @param list<WordScore> $scores
     *
     * @return list<string> words, lost, lost %, on purpose, with reason, split, surplus, summed over the scores
     */
    private function numberCellsOfASum(array $scores): array
    {
        $sum = static fn(\Closure $number): int => array_sum(array_map($number, $scores));
        $words = $sum(static fn(WordScore $score): int => $score->words);
        $lost = $sum(static fn(WordScore $score): int => $score->lost);
        $lostShare = $words === 0 ? 0.0 : 100 * $lost / $words;
        $others = array_map($sum, [
            static fn(WordScore $score): int => $score->onPurpose,
            static fn(WordScore $score): int => $score->lossWithReasonTotal(),
            static fn(WordScore $score): int => $score->split,
            static fn(WordScore $score): int => $score->surplus,
        ]);

        return [(string) $words, (string) $lost, $this->formatPercent($lostShare), ...array_map('strval', $others)];
    }

    /**
     * The line below the sums that names the loss with a reason per reason over the documents, empty when there is none.
     *
     * @param list<WordScore> $scores the documents with numbers
     */
    private function lineOfTheLossWithAReason(array $scores): string
    {
        $byReason = [];

        foreach ($scores as $score) {
            foreach ($score->lossWithReason as $reason => $count) {
                $byReason[$reason] = ($byReason[$reason] ?? 0) + $count;
            }
        }

        $byReason = array_filter($byReason);

        if ($byReason === []) {
            return '';
        }

        ksort($byReason, SORT_STRING);
        $parts = array_map(static fn(string $reason, int $count): string => $reason . ' ' . $count, array_keys($byReason), $byReason);

        return 'loss with a reason: ' . implode(', ', $parts) . "\n";
    }

    /**
     * The documents out of scope (DocumentCatalogue::isOutOfScope) are in no row of a kind and not in the total, so a
     * document the library does not cover does not hide the others; their own row follows the total.
     *
     * @param list<WordScore> $sorted     the documents in scope
     * @param list<WordScore> $outOfScope the documents out of scope
     *
     * @return list<list<string>> a row per kind (when the catalogue knows kinds), the total and the row of the documents
     *                            out of scope (when there are any)
     */
    private function sumRows(array $sorted, array $outOfScope, DocumentCatalogue $catalogue, bool $withKind): array
    {
        $rows = [];

        if ($withKind) {
            $byKind = [];

            foreach ($sorted as $score) {
                $byKind[$catalogue->kindOf($score->id) ?? self::NONE][] = $score;
            }

            foreach ($byKind as $kind => $scores) {
                $rows[] = $this->sumRow(sprintf('%s (%d)', $kind, count($scores)), $scores, $withKind);
            }
        }

        $rows[] = $this->sumRow(sprintf('total (%d)', count($sorted)), $sorted, $withKind);

        if ($outOfScope !== []) {
            $rows[] = $this->sumRow(sprintf('out of scope (%d)', count($outOfScope)), $outOfScope, $withKind);
        }

        return $rows;
    }

    /**
     * @param list<WordScore> $scores
     *
     * @return list<string>
     */
    private function sumRow(string $label, array $scores, bool $withKind): array
    {
        $sum = static fn(\Closure $number): int => array_sum(array_map($number, $scores));
        $formCounts = array_map(static fn(string $name): int => $sum(static fn(WordScore $score): int => $score->formCount($name)), array_keys(self::FORM_ABBREVIATIONS));
        $numbers = $this->numberCellsOfASum($scores);

        return [$label, ...($withKind ? [''] : []), '', ...$numbers, $this->worstStepOf($scores), ...array_map('strval', $formCounts)];
    }

    /**
     * The step that loses the most words over the documents that lose words in the end, with that number, leaving out
     * the stages that remove words on purpose in documents without the list (WordScore::isStepRemovingOnPurpose); the
     * first of equals in the order of the chain.
     *
     * @param list<WordScore> $scores
     */
    private function worstStepOf(array $scores): string
    {
        $lostByStep = [];

        foreach (array_filter($scores, static fn(WordScore $score): bool => $score->lost > 0) as $score) {
            foreach ($score->steps as $step) {
                if (!$score->isStepRemovingOnPurpose($step['name'])) {
                    $lostByStep[$step['name']] = ($lostByStep[$step['name']] ?? 0) + $step['lost'];
                }
            }
        }

        $lostByStep = array_filter($lostByStep);
        arsort($lostByStep);
        $worst = array_key_first($lostByStep);

        return $worst === null ? self::NONE : $worst . ' ' . $lostByStep[$worst];
    }

    /**
     * @param array<array-key, WordScore> $scores
     * @param array<string, string>       $notMeasured documents => why, one line per reason in the order of the documents
     * @param list<string>                $unavailable
     * @param list<string>                $skipped
     */
    private function listsOfDocuments(array $scores, array $notMeasured, array $unavailable, array $skipped): string
    {
        $idsWhere = static fn(\Closure $isListed): array => array_values(array_map(
            static fn(WordScore $score): string => $score->id,
            array_filter($scores, $isListed),
        ));
        $lists = [];

        foreach ($notMeasured as $id => $reason) {
            $lists['not measured (' . $reason . ')'][] = (string) $id;
        }

        $lists += [
            'unavailable (not loaded or not recorded)' => $unavailable,
            'skipped (more pages than the page limit)' => $skipped,
            'no text (no numbers)' => $idsWhere(static fn(WordScore $score): bool => $score->path === WordsJsonFormatter::PATH_NO_TEXT),
            'stages not traced (the steps are reading and end only)' => $idsWhere(static fn(WordScore $score): bool => $score->path === WordsJsonFormatter::PATH_LAYOUT && !$score->stagesTraced),
        ];
        $text = sprintf("%d documents measured\n", count(array_filter($scores, static fn(WordScore $score): bool => $score->hasNumbers())));

        foreach ($lists as $label => $ids) {
            if ($ids !== []) {
                $text .= $label . ': ' . implode(', ', $ids) . "\n";
            }
        }

        foreach ($scores as $score) {
            if ($score->path === WordsJsonFormatter::PATH_FAILED) {
                $text .= sprintf("measure failed: %s (%s)\n", $score->id, $score->error ?? '');
            }
        }

        return $text;
    }

    /**
     * @return list<string> the changed numbers as "name a -> b"
     */
    private function changesOf(WordScore $before, WordScore $after): array
    {
        $pairs = [
            'path' => [$before->path, $after->path],
            'lost' => [$before->lost, $after->lost],
            'on purpose' => [$before->onPurpose, $after->onPurpose],
            'with reason' => [$before->lossWithReasonTotal(), $after->lossWithReasonTotal()],
            'split' => [$before->split, $after->split],
            'surplus' => [$before->surplus, $after->surplus],
        ];

        foreach (self::FORM_ABBREVIATIONS as $name => $abbreviation) {
            $pairs[$abbreviation] = [$before->formCount($name), $after->formCount($name)];
        }

        $changes = [];

        foreach ($pairs as $label => [$old, $new]) {
            if ($old !== $new) {
                $changes[] = $label . ' ' . $old . self::ARROW . $new;
            }
        }

        return $changes;
    }

    /**
     * @param list<string>             $common
     * @param array<string, WordScore> $base
     * @param array<string, WordScore> $head
     */
    private function totalOfComparison(array $common, array $base, array $head): string
    {
        $numbers = [
            'lost' => static fn(WordScore $score): int => $score->lost,
            'on purpose' => static fn(WordScore $score): int => $score->onPurpose,
            'with reason' => static fn(WordScore $score): int => $score->lossWithReasonTotal(),
            'split' => static fn(WordScore $score): int => $score->split,
            'surplus' => static fn(WordScore $score): int => $score->surplus,
        ];
        $sum = static fn(array $scores, \Closure $number): int => array_sum(array_map(static fn(string $id): int => $number($scores[$id]), $common));
        $parts = [];

        foreach ($numbers as $label => $number) {
            $parts[] = $label . ' ' . $sum($base, $number) . self::ARROW . $sum($head, $number);
        }

        return sprintf("total of %d documents: %s\n", count($common), implode(', ', $parts));
    }

    /**
     * @param array<array-key, WordScore> $scores
     *
     * @return array<string, WordScore>
     */
    private function byId(array $scores): array
    {
        $byId = [];

        foreach ($scores as $score) {
            $byId[$score->id] = $score;
        }

        return $byId;
    }

    private function documentNumbers(WordScore $score): string
    {
        $traced = $score->path === WordsJsonFormatter::PATH_LAYOUT && !$score->stagesTraced ? ', stages not traced' : '';
        $rows = [
            ['words of pdftotext', (string) $score->words, ''],
            ['found', (string) $score->found, ''],
            ['joined', (string) $score->joined, '(pieces of words that the document holds whole)'],
            ['split', (string) $score->split, '(words that the document holds cut into pieces: two or three parts, or single letters of a spaced word)'],
            ['lost', (string) $score->lost, '(' . $this->formatPercent($score->lostShare()) . ' %)'],
            ['on purpose', (string) $score->onPurpose, $score->listed ? '(text the library lists as removed rightly)' : '(page numbers and running headers)'],
            ['with reason', (string) $score->lossWithReasonTotal(), '(text the library lists as dropped with a known reason)'],
            ...$this->rowsOfTheLossWithAReason($score),
            ['surplus', (string) $score->surplus, '(words that the document holds more often than pdftotext)'],
        ];

        return sprintf("%s: %s path%s\n", $score->id, $score->path, $traced) . $this->alignedLines($rows, $this->columnWidths($rows), [1 => true]);
    }

    /**
     * @return list<list<string>> a row per reason of the loss with a reason, indented
     */
    private function rowsOfTheLossWithAReason(WordScore $score): array
    {
        return array_map(
            static fn(string $reason, int $count): array => ['  ' . $reason, (string) $count, ''],
            array_keys($score->lossWithReason),
            array_values($score->lossWithReason),
        );
    }

    private function documentSteps(WordScore $score): string
    {
        $rows = $score->listed ? $this->rowsOfListedSteps($score) : $this->rowsOfUnlistedSteps($score);
        $rightAligned = array_fill_keys(range(1, count($rows[0]) - 1), true);

        return "steps (each state against the one before it; a word that one step loses can come back in a later one):\n"
            . $this->alignedLines($rows, $this->columnWidths($rows), $rightAligned);
    }

    /**
     * @return non-empty-list<list<string>> the header and a row per step with the words of its entries
     */
    private function rowsOfListedSteps(WordScore $score): array
    {
        $rows = [['  step', 'lost', 'surplus', 'on purpose', 'with reason']];

        foreach ($score->steps as $step) {
            $rows[] = ['  ' . $step['name'], (string) $step['lost'], (string) $step['surplus'], (string) ($step['onPurpose'] ?? 0), (string) ($step['withReason'] ?? 0)];
        }

        return $rows;
    }

    /**
     * @return non-empty-list<list<string>> the header and a row per step, the stages that remove on purpose marked
     */
    private function rowsOfUnlistedSteps(WordScore $score): array
    {
        $rows = [['  step', 'lost', 'surplus']];

        foreach ($score->steps as $step) {
            $onPurpose = $score->isStepRemovingOnPurpose($step['name']) ? 'on purpose' : '';
            $rows[] = ['  ' . $step['name'], (string) $step['lost'], (string) $step['surplus'], $onPurpose];
        }

        return $rows;
    }

    private function documentPages(WordScore $score): string
    {
        if ($score->lostCountByPage === []) {
            return "no page loses words\n";
        }

        $counts = $score->lostCountByPage;
        $pages = array_keys($counts);
        usort($pages, static fn(int $a, int $b): int => [$counts[$b], $a] <=> [$counts[$a], $b]);
        $rows = [['  page', 'lost', 'words']];

        foreach (array_slice($pages, 0, self::MAX_PAGES_SHOWN) as $page) {
            $rows[] = ['  ' . $page, (string) $counts[$page], $this->listedWords($score->lostByPage[$page] ?? null, $counts[$page])];
        }

        return sprintf("pages with the most lost words (%d pages lose words; without those removed on purpose):\n", count($pages))
            . $this->alignedLines($rows, $this->columnWidths($rows), [0 => true, 1 => true]);
    }

    /**
     * @param array<array-key, int>|null $words word => count, the most frequent first
     */
    private function listedWords(?array $words, int $lost): string
    {
        if ($words === null) {
            return '(words not listed)';
        }

        $listed = [];

        foreach ($words as $word => $count) {
            $listed[] = $count === 1 ? (string) $word : $word . '×' . $count;
        }

        return implode(' ', $listed) . (array_sum($words) < $lost ? ' …' : '');
    }

    private function documentForms(WordScore $score): string
    {
        $text = "suspicious forms:\n";

        foreach (array_keys(self::FORM_ABBREVIATIONS) as $name) {
            $text .= sprintf("  %s: %d\n", $name, $score->formCount($name));

            foreach ($score->forms[$name]['places'] ?? [] as $place) {
                $text .= sprintf("    page %d: %s\n", $place['page'], $place['text']);
            }
        }

        return $text;
    }

    private function formatPercent(float $share): string
    {
        return number_format($share, 1, '.', '');
    }

    /**
     * @param list<list<string>> $rows
     *
     * @return array<int, int> the widest cell of every column
     */
    private function columnWidths(array $rows): array
    {
        $widths = [];

        foreach ($rows as $row) {
            foreach ($row as $column => $cell) {
                $widths[$column] = max($widths[$column] ?? 0, mb_strwidth($cell));
            }
        }

        return $widths;
    }

    /**
     * Lines of cells padded to the widths, numbers to the right, columns separated by two spaces, no trailing spaces.
     *
     * @param list<list<string>> $rows
     * @param array<int, int>    $widths
     * @param array<int, true>   $rightAligned
     */
    private function alignedLines(array $rows, array $widths, array $rightAligned): string
    {
        $text = '';

        foreach ($rows as $row) {
            $cells = [];

            foreach ($row as $column => $cell) {
                $padding = str_repeat(' ', max(0, $widths[$column] - mb_strwidth($cell)));
                $cells[] = isset($rightAligned[$column]) ? $padding . $cell : $cell . $padding;
            }

            $text .= rtrim(implode(self::COLUMN_SEPARATOR, $cells)) . "\n";
        }

        return $text;
    }
}
