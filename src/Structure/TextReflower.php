<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;

/**
 * Turns the raw output of pdftotext (hard line breaks, pages separated by form feeds) into readable blocks.
 *
 * The rules are heuristics and meant for the plain prose of parliamentary documents. Tables, columns, images
 * and footnotes are not reconstructed.
 *
 * @internal Fallback of the conversion (plain text without layout), used by PdfReader, not part of the public API.
 */
final class TextReflower
{
    /** A closing bracket is not a sentence end: "(siehe Antwort 2)" continues the sentence. */
    private const SENTENCE_END_PATTERN = '/[.!?:;»"]$/u';
    private const LIST_MARKER_ONLY_PATTERN = '/^(?:\d{1,2}[.)]|[a-z]\)|[•–-])$/u';
    private const LIST_ITEM_START_PATTERN = '/^(?:\d{1,2}[.)]|[a-z]\)|[•–])\s+\S/u';

    /** A line shorter than this share of the usual line width, ending a sentence, ends its paragraph. */
    private const SHORT_LINE_RATIO = 0.8;
    private const USUAL_WIDTH_PERCENTILE = 0.9;

    /**
     * Running text breaks a line only when the next word no longer fits. If the first word of the next line would
     * still have fitted (with this many characters to spare, to allow for proportional fonts), the line ended early,
     * which marks the end of a paragraph.
     */
    private const FIT_TOLERANCE = 2;

    private const MAX_HEADING_LENGTH = 80;
    private const MIN_FOLLOWING_LENGTH = 40;
    private const MAX_TITLE_LINES = 3;
    private const MIN_TITLE_LENGTH = 25;
    private const MAX_TITLE_LENGTH = 300;

    private readonly string $pageNumberPattern;
    private readonly string $numberOnlyPattern;

    public function __construct(private readonly LineJoiner $lineJoiner = new LineJoiner(), Conventions $conventions = new Conventions())
    {
        $this->pageNumberPattern = $conventions->pageNumberPattern();
        // The plain text of the standard conventions also carries the number without its last part ("23.5123").
        $short = $conventions->businessNumberPattern === (new Conventions())->businessNumberPattern ? '|\d{2}\.\d{3,5}' : '';
        $this->numberOnlyPattern = '/^(?:' . $conventions->businessNumber() . $short . ')$/u';
    }

    public function reflow(string $rawText): Document
    {
        return $this->reflowWithRemovedTexts($rawText)->document;
    }

    /**
     * Reflows the text as reflow() does and lists the text it removes on the way, each on its PDF page (the position
     * of the page in the text of pdftotext, counted from 1, empty pages included).
     */
    public function reflowWithRemovedTexts(string $rawText): ReflowedText
    {
        [$pages, $pdfPages] = $this->splitIntoPages($rawText);

        if ($pages === []) {
            return new ReflowedText(new Document(null, []), []);
        }

        [$title, $pages, $removedNumber] = $this->takeTitleFromTheFirstPage($pages, $pdfPages[0]);
        [$pages, $removedPageNumbers] = $this->removePageNumbers($pages, $pdfPages);
        [$pages, $removedRunningLines] = $this->removeRunningHeadersAndFooters($pages, $pdfPages);

        return new ReflowedText($this->documentOfPages($title, $pages), [...$removedNumber, ...$removedPageNumbers, ...$removedRunningLines]);
    }

    /**
     * @param list<list<string>> $pages
     */
    private function documentOfPages(?string $title, array $pages): Document
    {
        $paragraphs = [];
        foreach ($pages as $lines) {
            $pageParagraphs = $this->paragraphsOfPage($lines);

            if ($paragraphs !== [] && $pageParagraphs !== [] && $this->continuesOverPageBreak($paragraphs[array_key_last($paragraphs)], $pageParagraphs[0])) {
                $last = array_key_last($paragraphs);
                $paragraphs[$last] = [
                    'text' => $this->lineJoiner->join($paragraphs[$last]['text'], $pageParagraphs[0]['text']),
                    'lines' => $paragraphs[$last]['lines'] + $pageParagraphs[0]['lines'],
                ];
                array_shift($pageParagraphs);
            }

            array_push($paragraphs, ...$pageParagraphs);
        }

        return new Document($title, $this->classify($paragraphs));
    }

    /**
     * @return array{0: list<list<string>>, 1: list<int>} the trimmed lines of every page that has any text (blank
     *                                                    lines stay as ''), and beside them the PDF page of each
     */
    private function splitIntoPages(string $rawText): array
    {
        $pages = [];
        $pdfPages = [];

        foreach (explode("\f", str_replace(["\r\n", "\r"], "\n", $rawText)) as $pageIndex => $pageText) {
            $lines = array_map(static fn(string $line): string => trim($line), explode("\n", $pageText));

            while ($lines !== [] && $lines[0] === '') {
                array_shift($lines);
            }
            while ($lines !== [] && $lines[array_key_last($lines)] === '') {
                array_pop($lines);
            }

            if ($lines !== []) {
                $pages[] = $lines;
                $pdfPages[] = $pageIndex + 1;
            }
        }

        return [$pages, $pdfPages];
    }

    /**
     * The first block of the first page is the title when it is followed, with at most one blank line between,
     * by a line that only holds the document number ("Motion betreffend ...", blank, "23.5123.01"). The title
     * lines and the number line are taken out of the text; the number line is listed as removed (the title lines are
     * kept as the title of the document).
     *
     * @param list<list<string>> $pages
     *
     * @return array{0: ?string, 1: list<list<string>>, 2: list<RemovedText>}
     */
    private function takeTitleFromTheFirstPage(array $pages, int $pdfPage): array
    {
        $lines = $pages[0];

        $titleLines = [];
        $numberLine = null;

        foreach ($lines as $index => $line) {
            if ($line === '') {
                // The number may follow after one blank line.
                if ($titleLines !== [] && preg_match($this->numberOnlyPattern, $lines[$index + 1] ?? '') === 1) {
                    $numberLine = $index + 1;
                }
                break;
            }

            if (preg_match($this->numberOnlyPattern, $line) === 1) {
                $numberLine = $index;
                break;
            }

            $titleLines[] = $line;

            if (count($titleLines) > self::MAX_TITLE_LINES) {
                break;
            }
        }

        $title = implode(' ', $titleLines);

        if ($numberLine === null || count($titleLines) > self::MAX_TITLE_LINES || mb_strlen($title) < self::MIN_TITLE_LENGTH || mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            return [null, $pages, []];
        }

        $removed = [new RemovedText($pdfPage, $lines[$numberLine], RemovalReason::DocumentNumberUnderTheTitle)];

        $pages[0] = self::withBlankLines($lines, range(0, $numberLine));

        return [$title, $pages, $removed];
    }

    /**
     * @param list<list<string>> $pages
     * @param list<int>          $pdfPages the PDF page of each page
     *
     * @return array{0: list<list<string>>, 1: list<RemovedText>}
     */
    private function removePageNumbers(array $pages, array $pdfPages): array
    {
        $removed = [];

        foreach ($pages as $pageIndex => $lines) {
            $filled = array_keys(array_filter($lines, static fn(string $line): bool => $line !== ''));

            if (count($filled) < 2) {
                continue;
            }

            $numberEdges = array_values(array_filter(
                [$filled[0], $filled[array_key_last($filled)]],
                fn(int $edge): bool => preg_match($this->pageNumberPattern, $lines[$edge]) === 1,
            ));
            foreach ($numberEdges as $edge) {
                $removed[] = new RemovedText($pdfPages[$pageIndex], $lines[$edge], RemovalReason::PageNumber);
            }

            $pages[$pageIndex] = self::withBlankLines($lines, $numberEdges);
        }

        return [$pages, $removed];
    }

    /**
     * In documents of three or more pages, a line that opens or closes at least half of the pages is a running
     * header or footer.
     *
     * @param list<list<string>> $pages
     * @param list<int>          $pdfPages the PDF page of each page
     *
     * @return array{0: list<list<string>>, 1: list<RemovedText>}
     */
    private function removeRunningHeadersAndFooters(array $pages, array $pdfPages): array
    {
        $pageCount = count($pages);

        if ($pageCount < 3) {
            return [$pages, []];
        }

        $threshold = max(2, (int) ceil($pageCount / 2));
        $openers = [];
        $closers = [];

        foreach ($pages as $lines) {
            $filled = array_keys(array_filter($lines, static fn(string $line): bool => $line !== ''));
            if (count($filled) < 2) {
                continue;
            }
            $openingKey = $this->repetitionKey($lines[$filled[0]]);
            $closingKey = $this->repetitionKey($lines[$filled[array_key_last($filled)]]);
            $openers[$openingKey] = ($openers[$openingKey] ?? 0) + 1;
            $closers[$closingKey] = ($closers[$closingKey] ?? 0) + 1;
        }

        $removed = [];
        foreach ($pages as $pageIndex => $lines) {
            $filled = array_keys(array_filter($lines, static fn(string $line): bool => $line !== ''));
            if (count($filled) < 2) {
                continue;
            }
            $opening = $filled[0];
            $closing = $filled[array_key_last($filled)];
            $repeatedEdges = array_filter([
                $opening => ($openers[$this->repetitionKey($lines[$opening])] ?? 0) >= $threshold,
                $closing => ($closers[$this->repetitionKey($lines[$closing])] ?? 0) >= $threshold,
            ]);
            foreach (array_keys($repeatedEdges) as $edge) {
                if (RemovedText::holdsAVisibleCharacter($lines[$edge])) {
                    $removed[] = new RemovedText($pdfPages[$pageIndex], $lines[$edge], RemovalReason::RunningHeaderOrFooter);
                }
            }
            $pages[$pageIndex] = self::withBlankLines($lines, array_keys($repeatedEdges));
        }

        return [$pages, $removed];
    }

    /**
     * @param list<string> $lines
     * @param list<int>    $indexes the lines to blank
     *
     * @return list<string>
     */
    private static function withBlankLines(array $lines, array $indexes): array
    {
        return array_map(
            static fn(string $line, int $index): string => in_array($index, $indexes, true) ? '' : $line,
            $lines,
            array_keys($lines),
        );
    }

    /**
     * Lines that differ only in digits (a header with a page counter) count as the same line.
     */
    private function repetitionKey(string $line): string
    {
        return (string) preg_replace('/\d+/u', '0', mb_strtolower($line));
    }

    /**
     * @param list<string> $lines
     *
     * @return list<array{text: string, lines: int}>
     */
    private function paragraphsOfPage(array $lines): array
    {
        $usualWidth = $this->usualLineWidth($lines);
        $paragraphs = [];
        $current = null;
        $currentLines = 0;
        $pendingMarker = null;

        $flush = static function () use (&$paragraphs, &$current, &$currentLines): void {
            if ($current !== null) {
                $paragraphs[] = ['text' => $current, 'lines' => $currentLines];
            }
            $current = null;
            $currentLines = 0;
        };

        $lineCount = count($lines);
        foreach ($lines as $position => $line) {
            if ($line === '') {
                $flush();
                continue;
            }

            if (preg_match(self::LIST_MARKER_ONLY_PATTERN, $line) === 1) {
                $flush();
                $pendingMarker = $line;
                continue;
            }

            if ($pendingMarker !== null) {
                $current = $pendingMarker . ' ' . $line;
                $currentLines = 1;
                $pendingMarker = null;
            } elseif ($current !== null && preg_match(self::LIST_ITEM_START_PATTERN, $line) === 1) {
                $flush();
                $current = $line;
                $currentLines = 1;
            } elseif ($current === null) {
                $current = $line;
                $currentLines = 1;
            } else {
                $current = $this->lineJoiner->join($current, $line);
                ++$currentLines;
            }

            $endsSentence = preg_match(self::SENTENCE_END_PATTERN, $line) === 1;
            $endedEarly = $endsSentence && $this->endedBeforeTheLineWasFull($line, $lines[$position + 1] ?? '', $usualWidth);
            $endsParagraph = $endedEarly;
            $nextStartsListItem = $position + 1 < $lineCount && preg_match(self::LIST_ITEM_START_PATTERN, $lines[$position + 1]) === 1;

            if ($endsParagraph || $nextStartsListItem) {
                $flush();
            }
        }

        $flush();

        return $paragraphs;
    }

    /**
     * Whether the line is clearly shorter than a full line, either in general or because the first word of the
     * next line would still have fitted on it.
     */
    private function endedBeforeTheLineWasFull(string $line, string $nextLine, float $usualWidth): bool
    {
        $length = mb_strlen($line);

        if ($length < self::SHORT_LINE_RATIO * $usualWidth) {
            return true;
        }

        if ($nextLine === '') {
            return false;
        }

        return $length + 1 + mb_strlen((string) strtok($nextLine, ' ')) + self::FIT_TOLERANCE < $usualWidth;
    }

    /**
     * The width of a typical full line: the 80th percentile of the line lengths of the page, so that a few
     * very long or very short lines do not distort it.
     *
     * @param list<string> $lines
     */
    private function usualLineWidth(array $lines): float
    {
        $lengths = array_map('mb_strlen', array_values(array_filter($lines, static fn(string $line): bool => $line !== '')));
        sort($lengths);

        if ($lengths === []) {
            return 0.0;
        }

        return (float) $lengths[(int) floor(self::USUAL_WIDTH_PERCENTILE * (count($lengths) - 1))];
    }

    /**
     * A paragraph that stops without a sentence end at the bottom of a page continues at the top of the next one.
     *
     * @param array{text: string, lines: int} $previous
     * @param array{text: string, lines: int} $next
     */
    private function continuesOverPageBreak(array $previous, array $next): bool
    {
        $previousIsRunningText = $previous['lines'] > 1
            || mb_strlen($previous['text']) > self::MAX_HEADING_LENGTH
            || preg_match('/^\p{Ll}/u', $next['text']) === 1;

        return $previousIsRunningText
            && preg_match(self::SENTENCE_END_PATTERN, $previous['text']) !== 1
            && preg_match(self::LIST_ITEM_START_PATTERN, $next['text']) !== 1;
    }

    /**
     * @param list<array{text: string, lines: int}> $paragraphs
     *
     * @return list<TextBlock>
     */
    private function classify(array $paragraphs): array
    {
        $blocks = [];

        foreach ($paragraphs as $index => $paragraph) {
            $following = $paragraphs[$index + 1]['text'] ?? null;
            $isHeading = $paragraph['lines'] === 1
                && mb_strlen($paragraph['text']) <= self::MAX_HEADING_LENGTH
                && preg_match(self::SENTENCE_END_PATTERN, $paragraph['text']) !== 1
                && preg_match($this->numberOnlyPattern, $paragraph['text']) !== 1
                && preg_match(self::LIST_ITEM_START_PATTERN, $paragraph['text']) !== 1
                && preg_match('/^[\p{Lu}\d]/u', $paragraph['text']) === 1
                && $following !== null
                && mb_strlen($following) >= self::MIN_FOLLOWING_LENGTH;

            $blocks[] = new TextBlock($isHeading ? BlockKind::Heading : BlockKind::Paragraph, $paragraph['text']);
        }

        return $blocks;
    }
}
