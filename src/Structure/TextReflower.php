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
 *
 * @phpstan-type Paragraph array{text: string, lines: int, pdfPage: int}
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
    public function reflowWithRemovedTexts(string $rawText): DocumentWithRemovedTexts
    {
        [$pages, $pdfPages] = $this->splitIntoPages($rawText);

        if ($pages === []) {
            return new DocumentWithRemovedTexts(new Document(null, []), []);
        }

        [$title, $pages, $removedNumber] = $this->takeTitleFromTheFirstPage($pages, $pdfPages[0]);
        [$pages, $removedPageNumbers] = $this->removePageNumbers($pages, $pdfPages);
        [$pages, $removedRunningLines] = $this->removeRunningHeadersAndFooters($pages, $pdfPages);

        $blocks = $this->classify($this->paragraphsOfPages($pages, $pdfPages));

        return new DocumentWithRemovedTexts(new Document($title, $blocks), [...$removedNumber, ...$removedPageNumbers, ...$removedRunningLines]);
    }

    /**
     * Reflows some pages that lie inside a document (the scan pages among pages the layout reads) as
     * reflowWithRemovedTexts() does, with two differences: no title is taken from the first page, and every block
     * carries the PDF page it starts on (a paragraph joined over a page break keeps the page it started on). Page
     * numbers and running lines are removed and listed on their PDF pages.
     *
     * @param array<int, string> $textsByPdfPage the text of pdftotext of each page, by PDF page from 1, ascending
     */
    public function reflowPages(array $textsByPdfPage): DocumentWithRemovedTexts
    {
        $pages = [];
        $pdfPages = [];
        foreach ($textsByPdfPage as $pdfPage => $pageText) {
            $lines = self::trimmedLinesOf(self::withUnixLineBreaks($pageText));
            if ($lines !== []) {
                $pages[] = $lines;
                $pdfPages[] = $pdfPage;
            }
        }

        [$pages, $removedPageNumbers] = $this->removePageNumbers($pages, $pdfPages);
        [$pages, $removedRunningLines] = $this->removeRunningHeadersAndFooters($pages, $pdfPages);

        $paragraphs = $this->paragraphsOfPages($pages, $pdfPages);
        $blocks = array_map(
            static fn(TextBlock $block, array $paragraph): TextBlock => $block->onPage($paragraph['pdfPage'], null),
            $this->classify($paragraphs),
            $paragraphs,
        );

        return new DocumentWithRemovedTexts(new Document(null, $blocks), [...$removedPageNumbers, ...$removedRunningLines]);
    }

    /**
     * A marker line that ends a page without its text ("5." at the foot, the text at the top of the next page) goes
     * before the first text line of the next page with text, as if it stood there; that item starts a paragraph of
     * its own and is not joined to the paragraph above the page break.
     *
     * @param list<list<string>> $pages
     * @param list<int>          $pdfPages the PDF page of each page
     *
     * @return list<Paragraph>
     */
    private function paragraphsOfPages(array $pages, array $pdfPages): array
    {
        $paragraphs = [];
        $carriedMarker = null;
        foreach ($pages as $pageIndex => $lines) {
            [$pageParagraphs, $trailingMarker] = $this->paragraphsOfPage($lines, $pdfPages[$pageIndex], $carriedMarker);

            $paragraphs = $carriedMarker === null
                ? $this->joinedOverThePageBreak($paragraphs, $pageParagraphs)
                : [...$paragraphs, ...$pageParagraphs];
            $carriedMarker = $trailingMarker;
        }

        return self::withParagraph($paragraphs, $carriedMarker);
    }

    /**
     * Appends the paragraphs of a page; the first is joined to the last paragraph before it when it continues it over
     * the page break (the joined paragraph keeps the page it started on).
     *
     * @param list<Paragraph> $paragraphs     the paragraphs of the pages before
     * @param list<Paragraph> $pageParagraphs
     *
     * @return list<Paragraph>
     */
    private function joinedOverThePageBreak(array $paragraphs, array $pageParagraphs): array
    {
        if ($paragraphs === [] || $pageParagraphs === [] || !$this->continuesOverPageBreak($paragraphs[array_key_last($paragraphs)], $pageParagraphs[0])) {
            return [...$paragraphs, ...$pageParagraphs];
        }

        $last = array_key_last($paragraphs);
        $paragraphs[$last] = [
            'text' => $this->lineJoiner->join($paragraphs[$last]['text'], $pageParagraphs[0]['text']),
            'lines' => $paragraphs[$last]['lines'] + $pageParagraphs[0]['lines'],
            'pdfPage' => $paragraphs[$last]['pdfPage'],
        ];

        return [...$paragraphs, ...array_slice($pageParagraphs, 1)];
    }

    /**
     * @return array{0: list<list<string>>, 1: list<int>} the trimmed lines of every page that has any text (blank
     *                                                    lines stay as ''), and beside them the PDF page of each
     */
    private function splitIntoPages(string $rawText): array
    {
        $pages = [];
        $pdfPages = [];

        foreach (explode("\f", self::withUnixLineBreaks($rawText)) as $pageIndex => $pageText) {
            $lines = self::trimmedLinesOf($pageText);

            if ($lines !== []) {
                $pages[] = $lines;
                $pdfPages[] = $pageIndex + 1;
            }
        }

        return [$pages, $pdfPages];
    }

    private static function withUnixLineBreaks(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * @return list<string> the trimmed lines of the text of one page, without the blank lines at both ends (blank
     *                      lines inside stay as '')
     */
    private static function trimmedLinesOf(string $pageText): array
    {
        $lines = array_map(static fn(string $line): string => trim($line), explode("\n", $pageText));

        while ($lines !== [] && $lines[0] === '') {
            array_shift($lines);
        }
        while ($lines !== [] && $lines[array_key_last($lines)] === '') {
            array_pop($lines);
        }

        return $lines;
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

        $removed = array_filter([RemovedText::tryToList($pdfPage, $lines[$numberLine], RemovalReason::DocumentNumberUnderTheTitle)]);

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
                $removed[] = RemovedText::tryToList($pdfPages[$pageIndex], $lines[$edge], RemovalReason::PageNumber);
            }

            $pages[$pageIndex] = self::withBlankLines($lines, $numberEdges);
        }

        return [$pages, array_values(array_filter($removed))];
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
                $removed[] = RemovedText::tryToList($pdfPages[$pageIndex], $lines[$edge], RemovalReason::RunningHeaderOrFooter);
            }
            $pages[$pageIndex] = self::withBlankLines($lines, array_keys($repeatedEdges));
        }

        return [$pages, array_values(array_filter($removed))];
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
     * A line that is only a list marker goes before the next text line, also after a blank line. A marker line
     * followed by another marker line is a paragraph of its own. An item starts on the page of its marker.
     *
     * @param list<string>   $lines
     * @param ?Paragraph     $carriedMarker the marker line that ended the page before without its text
     *
     * @return array{0: list<Paragraph>, 1: ?Paragraph} the paragraphs of the page and the marker line that ends it
     *                                                  without a text line after it
     */
    private function paragraphsOfPage(array $lines, int $pdfPage, ?array $carriedMarker): array
    {
        $usualWidth = $this->usualLineWidth($lines);
        $paragraphs = [];
        $current = null;
        $pendingMarker = $carriedMarker;

        foreach ($lines as $position => $line) {
            if ($line === '' || preg_match(self::LIST_MARKER_ONLY_PATTERN, $line) === 1) {
                $paragraphs = self::withParagraph($paragraphs, $current);
                $current = null;
                if ($line !== '') {
                    $paragraphs = self::withParagraph($paragraphs, $pendingMarker);
                    $pendingMarker = ['text' => $line, 'lines' => 1, 'pdfPage' => $pdfPage];
                }
                continue;
            }

            if ($pendingMarker !== null) {
                $current = ['text' => $pendingMarker['text'] . ' ' . $line, 'lines' => 1, 'pdfPage' => $pendingMarker['pdfPage']];
                $pendingMarker = null;
            } else {
                [$paragraphs, $current] = $this->withTextLine($paragraphs, $current, $line, $pdfPage);
            }

            if ($this->endsParagraphAt($lines, $position, $usualWidth)) {
                $paragraphs = self::withParagraph($paragraphs, $current);
                $current = null;
            }
        }

        return [self::withParagraph($paragraphs, $current), $pendingMarker];
    }

    /**
     * Adds a text line to the open paragraph, or starts a paragraph with it on the given page (a list item ends the
     * open one).
     *
     * @param list<Paragraph> $paragraphs
     * @param ?Paragraph      $current
     *
     * @return array{0: list<Paragraph>, 1: Paragraph} the paragraphs and the open one
     */
    private function withTextLine(array $paragraphs, ?array $current, string $line, int $pdfPage): array
    {
        if ($current === null) {
            return [$paragraphs, ['text' => $line, 'lines' => 1, 'pdfPage' => $pdfPage]];
        }

        if (preg_match(self::LIST_ITEM_START_PATTERN, $line) === 1) {
            return [[...$paragraphs, $current], ['text' => $line, 'lines' => 1, 'pdfPage' => $pdfPage]];
        }

        return [$paragraphs, ['text' => $this->lineJoiner->join($current['text'], $line), 'lines' => $current['lines'] + 1, 'pdfPage' => $current['pdfPage']]];
    }

    /**
     * A paragraph ends after a line that ends a sentence before the line was full, and before a list item.
     *
     * @param list<string> $lines
     */
    private function endsParagraphAt(array $lines, int $position, float $usualWidth): bool
    {
        $line = $lines[$position];
        $nextLine = $lines[$position + 1] ?? null;
        $endedEarly = preg_match(self::SENTENCE_END_PATTERN, $line) === 1
            && $this->endedBeforeTheLineWasFull($line, $nextLine ?? '', $usualWidth);

        return $endedEarly || ($nextLine !== null && preg_match(self::LIST_ITEM_START_PATTERN, $nextLine) === 1);
    }

    /**
     * @param list<Paragraph> $paragraphs
     * @param ?Paragraph      $paragraph
     *
     * @return list<Paragraph>
     */
    private static function withParagraph(array $paragraphs, ?array $paragraph): array
    {
        return $paragraph === null ? $paragraphs : [...$paragraphs, $paragraph];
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
     * @param Paragraph $previous
     * @param Paragraph $next
     */
    private function continuesOverPageBreak(array $previous, array $next): bool
    {
        $previousIsRunningText = $previous['lines'] > 1
            || mb_strlen($previous['text']) > self::MAX_HEADING_LENGTH
            || preg_match('/^\p{Ll}/u', $next['text']) === 1;

        return $previousIsRunningText
            && preg_match(self::SENTENCE_END_PATTERN, $previous['text']) !== 1
            && preg_match(self::LIST_ITEM_START_PATTERN, $next['text']) !== 1
            && preg_match(self::LIST_MARKER_ONLY_PATTERN, $next['text']) !== 1;
    }

    /**
     * @param list<Paragraph> $paragraphs
     *
     * @return list<TextBlock> one block per paragraph, in their order
     */
    private function classify(array $paragraphs): array
    {
        $blocks = [];

        // A lone marker line is no heading and no following text of one.
        $texts = array_map(static fn(array $paragraph): string => $paragraph['text'], $paragraphs);
        $isMarker = array_map(static fn(string $text): bool => preg_match(self::LIST_MARKER_ONLY_PATTERN, $text) === 1, $texts);

        foreach ($paragraphs as $index => $paragraph) {
            $following = self::followingText($texts, $isMarker, $index);
            $isHeading = !$isMarker[$index]
                && $paragraph['lines'] === 1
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

    /**
     * @param list<string> $texts    the texts of the paragraphs
     * @param list<bool>   $isMarker whether each paragraph is a lone marker line
     *
     * @return ?string the text of the next paragraph after the one at the index that is no lone marker line
     */
    private static function followingText(array $texts, array $isMarker, int $index): ?string
    {
        for ($next = $index + 1; $next < count($texts); ++$next) {
            if (!$isMarker[$next]) {
                return $texts[$next];
            }
        }

        return null;
    }
}
