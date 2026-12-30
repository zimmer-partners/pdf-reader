<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Layout\VectorRegion;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;

/**
 * Finds the headings and their levels. Only the ranking of the styles counts, never absolute font sizes.
 *
 * A line is styled like a heading when it is larger than the body text, or bold in the body size, short, and not a
 * sentence (a closing quote alone ends no heading: "Anzug betreffend «Velorouten»"). A line that starts with a list
 * marker or ends in a hyphenated word belongs to running text, never a heading; the same goes for a line that continues
 * the line above it (the rest of a hyphenated word, the next line of a bullet item) and for the lines of a title
 * that wraps below the line with the document number. The level comes from, in this order: a PDF bookmark with the same text on the same page, the number in front
 * of the heading ("2.2.1"), the level learned from numbered headings of the same style, and finally the rank of the
 * style (next to numbered headings: the level of the nearest learned style that ranks the same or higher).
 *
 * A line set like the text is a heading too when the printed table of contents lists its number and title
 * (PrintedTableOfContents): the bold of some fonts is not reported. The number gives the level; a bookmark comes first.
 * A line that could be a list item ("1. Ausgangslage") is left to ListDetector, and a list of figures or attachments is
 * no evidence. No line inside a table of contents is a heading (the first line of a wrapped entry can be set large).
 *
 * Headings counted with letters and set like the text ("A. Antrag", "B. Begründung") have no style to go by:
 * LetteredHeadingFinder finds them by their place and their order.
 *
 * The lines of a grouped list of amounts (GroupedAmountListFinder) are rows of its table: its group rows are no
 * headings, not lettered ones either, not even with a bookmark of the same text. The same holds for the lines of a drawn
 * grid of amounts (AmountGridRows).
 *
 * The lines in the cells of a drawn grid (DrawnGridLines) are no headings either, but they count as evidence for the
 * others until the end: a document may set a title in a cell like the single heading on another page, and a number in a
 * cell shows the level of its style.
 *
 * Bookmarks and numbers count on every page. The style counts only on pages that carry running text in the body style:
 * attachments such as slide presentations or data sheets set almost everything large or bold and have no running text.
 *
 * Lines inside a vector graphic (GraphicRegionFilter::holdsLine()) are left alone: the labels of an organigram are no
 * headings and do not count for the body style; VectorFigureStage removes them later. Only regions that pass the checks
 * on the lines alone count (GraphicRegionFilter): a region with running text or with rows of values, or one of nothing
 * but background shapes that its text stands on, does not. A region is judged once, in the standard profile by this
 * stage: the draft it returns carries the answer for the later stages, also when it finds no heading. Known limit: a
 * region that VectorFigureStage refuses later as the decoration of a table is not known yet here (the tables come after
 * this stage); it is rare because pale fills are no longer drawn.
 */
final class HeadingDetector implements OrderedStage
{
    private const MAX_HEADING_LENGTH = 120;
    private const HYPHENATED_END_PATTERN = '/\p{L}-$/u';
    private const LIST_MARKER_START_PATTERN = '/^[•–-]\s/u';
    private const SIZE_TOLERANCE = 0.5;
    private const MIN_STYLE_OCCURRENCES = 2;
    private const MIN_LENGTH_FOR_PARTIAL_BOOKMARK_MATCH = 6;
    private const WRAPPED_LINE_DISTANCE = 1.6;
    private const WRAPPED_SUM_ROW_DISTANCE = 1.4;
    private const SAME_LEFT_TOLERANCE = 2.0;

    private readonly LineJoiner $lineJoiner;
    private readonly LetteredHeadingFinder $letteredHeadingFinder;
    private readonly TextCellRegionFinder $textCellRegions;
    private readonly PrintedTableOfContents $printedContents;
    private readonly GroupedAmountListFinder $amountLists;
    private readonly AmountGridRows $amountGrids;

    private readonly AmountText $amountText;
    private readonly string $documentNumberPattern;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->amountText = new AmountText($conventions);
        $this->documentNumberPattern = '/\b' . $conventions->businessNumber() . '\b/u';
        $this->lineJoiner = new LineJoiner();
        $this->textCellRegions = new TextCellRegionFinder(new TextCellRows($this->lineJoiner));
        $this->letteredHeadingFinder = new LetteredHeadingFinder();
        $this->printedContents = new PrintedTableOfContents();
        $this->amountLists = new GroupedAmountListFinder($this->amountText);
        $this->amountGrids = new AmountGridRows($this->amountText, $this->lineJoiner);
    }

    /**
     * Reads the lines before the table stages take them (they leave the lines of a table to it) and before the stages that read the headings.
     */
    public function runsAfter(): array
    {
        return [PageNumberRemover::class, MarginGlossExtractor::class];
    }

    public function runsBefore(): array
    {
        return [];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $draft = GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, $this->amountText);
        \assert($draft->regionsJudgedAsGraphics !== null);

        $bodyFontSize = GraphicRegionFilter::bodyFontSize($draft->items);
        $regionsByPage = [];
        foreach ($draft->regionsJudgedAsGraphics as $region) {
            $regionsByPage[$region->pageIndex][] = $region;
        }

        $drawnGridLines = DrawnGridLines::of($draft);
        $contentsRuns = $this->printedContents->findRuns($draft->items, $draft->emptiedPages(), $drawnGridLines);
        $positionsInContents = [];
        foreach ($contentsRuns as $start => $end) {
            $positionsInContents += array_fill($start, $end - $start, true);
        }

        $textLineIndexes = [];
        foreach ($draft->items as $index => $item) {
            if ($item->line !== null && !isset($positionsInContents[$index]) && !DotLeaderLine::isEntry($item->line->text) && !$this->liesInAGraphic($item->line, $regionsByPage[$item->pageIndex] ?? [], $bodyFontSize)) {
                $textLineIndexes[] = $index;
            }
        }

        if ($textLineIndexes === []) {
            return $draft;
        }

        [$bodySize, $bodyBold] = $this->bodyStyle($draft, $textLineIndexes);
        $pagesWithRunningText = $this->pagesWithRunningText($draft, $textLineIndexes, $bodySize, $bodyBold);
        $onPageWithRunningText = static fn(int $index): bool => isset($pagesWithRunningText[$draft->items[$index]->pageIndex]);
        $bookmarksByPage = $this->bookmarksByPage($draft->outline);

        // The lines of a table of text cells (a synopsis) are cells and the title row of its columns, no headings; a
        // region that TextCellTableDetector does not read as a table keeps its headings.
        $textCellLines = [];
        foreach ($this->textCellRegions->find($draft) as $table) {
            foreach ($table['lines'] as $cellLine) {
                $textCellLines[spl_object_id($cellLine)] = true;
            }
        }

        $amountListLines = [];
        foreach ([...$this->amountLists->find($draft), ...$this->amountGrids->find($draft)] as $list) {
            foreach ($list['lines'] as $listLine) {
                $amountListLines[spl_object_id($listLine)] = true;
            }
        }

        $numberedEntries = $this->collectNumberedEntriesOfTheTableOfContents($draft->items, $contentsRuns);

        $styled = [];
        $anchoredLevels = [];
        $listedLevels = [];
        foreach ($textLineIndexes as $index) {
            $item = $draft->items[$index];
            $line = $item->line;
            \assert($line !== null);

            // Its line stays in $textLineIndexes: the body style of the document counts it, too.
            if (isset($amountListLines[spl_object_id($line)])) {
                continue;
            }

            $goesOnAfterAColon = $this->isALargeLineThatGoesOnAfterAColon($draft, $index, $bodySize);

            if ($this->isStyledLikeAHeading($line, $bodySize, $bodyBold, $goesOnAfterAColon) && !isset($textCellLines[spl_object_id($line)])
                && !$this->breaksOffInRunningText($draft, $index)
                && !$this->continuesAHyphenatedWord($draft, $index, $styled) && !$this->belongsToTheBulletItemAbove($draft, $index)
                && !$this->continuesASumRow($draft, $index) && !$this->continuesTheTitleWithTheDocumentNumber($draft, $index)) {
                $styled[$index] = true;
            }

            $level = $this->levelFromBookmarkOrNumber($line, $item->pageIndex, isset($styled[$index]), $bookmarksByPage);
            if ($level !== null) {
                $anchoredLevels[$index] = $level;
            } elseif (!isset($textCellLines[spl_object_id($line)])) {
                $level = $this->levelOfTheListedNumber($line, $numberedEntries);
                if ($level !== null) {
                    $listedLevels[$index] = $level;
                }
            }
        }

        // A listed line set like the text teaches no style: its style is the style of the body.
        $levels = $anchoredLevels + $listedLevels + $this->levelsFromStyle(
            $draft,
            array_filter(array_diff_key($styled, $anchoredLevels + $listedLevels), $onPageWithRunningText, ARRAY_FILTER_USE_KEY),
            array_filter($anchoredLevels, $onPageWithRunningText, ARRAY_FILTER_USE_KEY),
        );
        ksort($levels);

        // A lettered heading stands alone: like a numbered one it never continues the heading above it.
        // The rows of a list of amounts are no headings here either, but stay in $textLineIndexes for the body style.
        $lineIndexesOutsideOfAmountLists = array_values(array_filter($textLineIndexes, static function (int $index) use ($draft, $amountListLines): bool {
            $line = $draft->items[$index]->line;

            return $line !== null && !isset($amountListLines[spl_object_id($line)]);
        }));
        $letteredLevels = $this->letteredHeadingFinder->find($draft, $lineIndexesOutsideOfAmountLists, $levels);
        // The lines of the drawn grids go only here, also those with a bookmark: until now they told how headings are styled.
        $levels = array_filter($levels + $letteredLevels, static function (int $index) use ($draft, $drawnGridLines): bool {
            $line = $draft->items[$index]->line;

            return $line !== null && !isset($drawnGridLines[spl_object_id($line)]);
        }, ARRAY_FILTER_USE_KEY);
        ksort($levels);

        return $draft->withItems($this->replaceByHeadings($draft, $levels, $anchoredLevels + $listedLevels + $letteredLevels));
    }

    /**
     * @param list<FlowItem>  $items
     * @param array<int, int> $runs  the tables of contents, see PrintedTableOfContents::findRuns()
     *
     * @return array<string, true> number and title of the numbered entries, see keyOfNumberedTitle()
     */
    private function collectNumberedEntriesOfTheTableOfContents(array $items, array $runs): array
    {
        $keys = [];

        foreach ($runs as $start => $end) {
            if ($this->printedContents->isListOfFiguresOrAttachments($items, $start)) {
                continue;
            }

            foreach ($this->printedContents->readEntries(array_slice($items, $start, $end - $start)) as ['title' => $title]) {
                $number = HeadingNumber::parse($title);
                if ($number !== null) {
                    $keys[$this->keyOfNumberedTitle($number)] = true;
                }
            }
        }

        return $keys;
    }

    private function keyOfNumberedTitle(HeadingNumber $number): string
    {
        return $number->number . ' ' . ComparisonKey::of($number->title);
    }

    /**
     * @param array<string, true> $numberedEntries
     */
    private function levelOfTheListedNumber(LayoutLine $line, array $numberedEntries): ?int
    {
        $number = HeadingNumber::parse($line->text);

        if ($number === null || ListMarker::ofLine($line) !== null || !isset($numberedEntries[$this->keyOfNumberedTitle($number)])) {
            return null;
        }

        return $this->cap($number->depth);
    }

    /**
     * @param list<int> $textLineIndexes
     *
     * @return array<int, true> page index => the page has at least one line in the body style
     */
    private function pagesWithRunningText(StructureDraft $draft, array $textLineIndexes, float $bodySize, bool $bodyBold): array
    {
        $pages = [];
        foreach ($textLineIndexes as $index) {
            $line = $draft->items[$index]->line;
            \assert($line !== null);

            if ($line->bold === $bodyBold && abs($line->fontSize - $bodySize) <= self::SIZE_TOLERANCE) {
                $pages[$draft->items[$index]->pageIndex] = true;
            }
        }

        return $pages;
    }

    /**
     * @param list<VectorRegion> $regionsOfThePage
     */
    private function liesInAGraphic(LayoutLine $line, array $regionsOfThePage, float $bodyFontSize): bool
    {
        foreach ($regionsOfThePage as $region) {
            if (GraphicRegionFilter::holdsLine($region, $line, $bodyFontSize)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<int> $textLineIndexes
     *
     * @return array{float, bool} size and boldness of the style with the most characters
     */
    private function bodyStyle(StructureDraft $draft, array $textLineIndexes): array
    {
        $charactersByStyle = [];
        $stylesByKey = [];

        foreach ($textLineIndexes as $index) {
            $line = $draft->items[$index]->line;
            \assert($line !== null);
            $charactersByStyle[$line->styleKey()] = ($charactersByStyle[$line->styleKey()] ?? 0) + mb_strlen($line->text);
            $stylesByKey[$line->styleKey()] = [$line->fontSize, $line->bold];
        }

        arsort($charactersByStyle);

        return $stylesByKey[array_key_first($charactersByStyle)];
    }

    /**
     * @param list<OutlineEntry> $outline
     *
     * @return array<int, list<array{key: string, depth: int}>>
     */
    private function bookmarksByPage(array $outline): array
    {
        $byPage = [];

        foreach ($outline as $entry) {
            $byPage[$entry->page][] = ['key' => ComparisonKey::of($entry->title), 'depth' => $entry->depth];
        }

        return $byPage;
    }

    private function isStyledLikeAHeading(LayoutLine $line, float $bodySize, bool $bodyBold, bool $goesOnAfterAColon): bool
    {
        if (mb_strlen($line->text) > self::MAX_HEADING_LENGTH
            || (SentenceEnd::isAtIgnoringClosingQuotes($line->text) && !$goesOnAfterAColon)
            || preg_match('/\p{L}/u', $line->text) !== 1
            || preg_match(self::LIST_MARKER_START_PATTERN, $line->text) === 1
            || $this->holdsADocumentNumber($line)
            || $this->endsInAnAmountApart($line)) {
            return false;
        }

        $larger = $line->fontSize > $bodySize + self::SIZE_TOLERANCE;
        $boldInBodySize = $line->bold && !$bodyBold && abs($line->fontSize - $bodySize) <= self::SIZE_TOLERANCE;

        return $larger || $boldInBodySize;
    }

    /**
     * A title set larger than the body text can wrap right after a colon ("... betreffend «Lohngleichheit:" /
     * "Lohngleichheitsanalysen für Unternehmen ...»"): the line is no sentence when the next line goes on in its style.
     * Only for larger lines: a bold lead-in in the body size ("Der Grosse Rat beschliesst:") is text.
     */
    private function isALargeLineThatGoesOnAfterAColon(StructureDraft $draft, int $index, float $bodySize): bool
    {
        $line = $draft->items[$index]->line;

        return $line !== null
            && $line->fontSize > $bodySize + self::SIZE_TOLERANCE
            && str_ends_with(FootnoteMarker::strip($line->text), ':')
            && isset($draft->items[$index + 1])
            && $this->continuesHeading($draft, [$index], $index + 1);
    }

    /**
     * The title of a document can wrap over several lines, with the document number on the first of them ("Anzug
     * betreffend ... der 26.5406.01" / "Ausführungsbestimmungen ..." / "einer ständigen Sachkommission ..."). The lines
     * below belong to that title, which TitleExtractor takes, even when their style is the style of the headings.
     */
    private function continuesTheTitleWithTheDocumentNumber(StructureDraft $draft, int $index): bool
    {
        for ($current = $index; $current >= 1; --$current) {
            $line = $draft->items[$current]->line;
            $above = $draft->items[$current - 1];

            if ($line === null || $above->line === null || $above->pageIndex !== $draft->items[$current]->pageIndex
                || $above->line->styleKey() !== $line->styleKey()
                || $line->top - $above->line->top > self::WRAPPED_LINE_DISTANCE * $above->line->height) {
                return false;
            }

            if ($this->holdsADocumentNumber($above->line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The rest of a word hyphenated at the end of the line above goes on in that line's paragraph ("Betreiberge-" /
     * "sellschaft bzw. eine Stiftung"), even when it is bold and the line above is not. A line above that is itself a
     * heading is the first line of a wrapped heading.
     *
     * @param array<int, true> $styled the lines above that are styled like headings
     */
    private function continuesAHyphenatedWord(StructureDraft $draft, int $index, array $styled): bool
    {
        $line = $draft->items[$index]->line;
        $above = $this->lineDirectlyAbove($draft, $index);

        return $line !== null
            && $above !== null
            && !isset($styled[$index - 1])
            && abs($above->fontSize - $line->fontSize) <= self::SIZE_TOLERANCE
            && preg_match(self::HYPHENATED_END_PATTERN, $above->text) === 1;
    }

    /**
     * The second line of a bullet item is set like the item, indented to its text, and can look like a heading ("- Lea
     * Steinle ... in der Er-" / "lenstrasse»" in large bold type).
     */
    private function belongsToTheBulletItemAbove(StructureDraft $draft, int $index): bool
    {
        $line = $draft->items[$index]->line;

        for ($current = $index; $line !== null; --$current) {
            $above = $this->lineDirectlyAbove($draft, $current);

            if ($above === null || $above->styleKey() !== $line->styleKey()) {
                return false;
            }

            $marker = ListMarker::ofLine($above);

            if ($marker !== null && !$marker->isOrdered()) {
                return $line->left > $above->left + self::SAME_LEFT_TOLERANCE;
            }

            if (abs($above->left - $line->left) > self::SAME_LEFT_TOLERANCE) {
                return false;
            }
        }

        return false;
    }

    /**
     * The line before this one on the same page, close enough below it and overlapping it sideways, so that it can be the
     * next line of the same text.
     */
    private function lineDirectlyAbove(StructureDraft $draft, int $index): ?LayoutLine
    {
        $current = $draft->items[$index];
        $previous = $draft->items[$index - 1] ?? null;

        if ($current->line === null || $previous?->line === null || $previous->pageIndex !== $current->pageIndex) {
            return null;
        }

        $distance = $current->line->top - $previous->line->top;

        $isCloseBelow = $distance > 0.0 && $distance <= self::WRAPPED_LINE_DISTANCE * $previous->line->height;
        $isInTheSameColumn = $previous->line->left < $current->line->right && $current->line->left < $previous->line->right;

        return $isCloseBelow && $isInTheSameColumn ? $previous->line : null;
    }

    /**
     * A line ending in a hyphenated word goes on in running text ("aufrechtzu-" in a list item), unless the next line
     * continues it in the same style: then it is the first line of a wrapped heading ("Naturhistori-" / "schen Museum").
     */
    private function breaksOffInRunningText(StructureDraft $draft, int $index): bool
    {
        $text = $draft->items[$index]->line->text ?? '';

        return preg_match(self::HYPHENATED_END_PATTERN, $text) === 1
            && !(isset($draft->items[$index + 1]) && $this->continuesHeading($draft, [$index], $index + 1));
    }

    /**
     * The label of a sum row can wrap ("Zwischentotal definitive" / "Standorte"): the amount stays on the first line,
     * the bold second line stands alone directly below it at the same left edge. It is no heading either.
     */
    private function continuesASumRow(StructureDraft $draft, int $index): bool
    {
        $previous = $draft->items[$index - 1] ?? null;
        $current = $draft->items[$index];

        if ($previous?->line === null || $current->line === null || $previous->pageIndex !== $current->pageIndex) {
            return false;
        }

        $distance = $current->line->top - $previous->line->top;

        return $current->line->bold
            && $previous->line->bold
            && $this->endsInAnAmountApart($previous->line)
            && abs($current->line->left - $previous->line->left) <= self::SAME_LEFT_TOLERANCE
            && $distance > 0.0
            && $distance <= self::WRAPPED_SUM_ROW_DISTANCE * $previous->line->height;
    }

    /**
     * pdftohtml puts the document number ("23.5123.01") on the same line as the title of the document or the address
     * on the cover page. Such a line belongs to the title, which TitleExtractor takes, and is no heading.
     */
    private function holdsADocumentNumber(LayoutLine $line): bool
    {
        return preg_match($this->documentNumberPattern, $line->text) === 1;
    }

    /**
     * A bold line with an amount at a tab stop ("Gesamtkosten    5’661’000") is the sum row of a table, which
     * TableDetector takes, and no heading.
     */
    private function endsInAnAmountApart(LayoutLine $line): bool
    {
        $segments = TableLine::segmentsOf($line);

        return count($segments) >= 2 && $this->amountText->isAmount($segments[array_key_last($segments)]->text);
    }

    /**
     * @param array<int, list<array{key: string, depth: int}>> $bookmarksByPage
     */
    private function levelFromBookmarkOrNumber(LayoutLine $line, int $pageIndex, bool $isStyled, array $bookmarksByPage): ?int
    {
        if (mb_strlen($line->text) > self::MAX_HEADING_LENGTH) {
            return null;
        }

        $key = ComparisonKey::of($line->text);

        foreach ($bookmarksByPage[$pageIndex + 1] ?? [] as $bookmark) {
            $sameText = $bookmark['key'] === $key;
            $firstPartOfAWrappedTitle = $isStyled && mb_strlen($key) >= self::MIN_LENGTH_FOR_PARTIAL_BOOKMARK_MATCH && str_starts_with($bookmark['key'], $key);

            if ($key !== '' && ($sameText || $firstPartOfAWrappedTitle)) {
                return $this->cap($bookmark['depth']);
            }
        }

        $number = $isStyled ? HeadingNumber::parse($line->text) : null;

        return $number === null ? null : $this->cap($number->depth);
    }

    /**
     * Levels for styled lines without a bookmark or number: the level that numbered headings of the same style have,
     * or else the rank of the style (only styles that occur at least twice).
     *
     * @param array<int, true> $unanchoredStyled
     * @param array<int, int>  $anchoredLevels
     *
     * @return array<int, int>
     */
    private function levelsFromStyle(StructureDraft $draft, array $unanchoredStyled, array $anchoredLevels): array
    {
        $learned = $this->levelsLearnedFromAnchoredHeadings($draft, $anchoredLevels);

        $counts = [];
        foreach (array_keys($unanchoredStyled) as $index) {
            $style = $draft->items[$index]->line?->styleKey() ?? '';
            $counts[$style] = ($counts[$style] ?? 0) + 1;
        }

        $recurringStyles = array_values(array_filter(
            array_keys($counts),
            static fn(string $style): bool => !isset($learned[$style]) && $counts[$style] >= self::MIN_STYLE_OCCURRENCES,
        ));

        $levelByStyle = $learned === [] ? $this->levelsFromRank($recurringStyles) : $this->levelsNextToLearnedStyles($recurringStyles, $learned);

        $levels = [];
        foreach (array_keys($unanchoredStyled) as $index) {
            $style = $draft->items[$index]->line?->styleKey() ?? '';
            $level = $learned[$style] ?? $levelByStyle[$style] ?? null;

            if ($level !== null) {
                $levels[$index] = $level;
            }
        }

        return $levels;
    }

    /**
     * Without numbered or bookmarked headings: the largest style is level 1, the next one level 2, ...
     *
     * @param list<string> $styles
     *
     * @return array<string, int>
     */
    private function levelsFromRank(array $styles): array
    {
        usort($styles, fn(string $a, string $b): int => $this->rankOf($b) <=> $this->rankOf($a));

        $levels = [];
        foreach ($styles as $rank => $style) {
            $levels[$style] = $this->cap($rank + 1);
        }

        return $levels;
    }

    /**
     * Next to numbered or bookmarked headings: a style takes the level of the nearest learned style that ranks the same
     * or higher; a style that ranks above every learned style is level 1.
     *
     * @param list<string>       $styles
     * @param array<string, int> $learned style key => level
     *
     * @return array<string, int>
     */
    private function levelsNextToLearnedStyles(array $styles, array $learned): array
    {
        $levels = [];

        foreach ($styles as $style) {
            $nearest = null;
            foreach (array_keys($learned) as $learnedStyle) {
                $ranksSameOrHigher = $this->rankOf($learnedStyle) >= $this->rankOf($style);

                if ($ranksSameOrHigher && ($nearest === null || $this->rankOf($learnedStyle) < $this->rankOf($nearest))) {
                    $nearest = $learnedStyle;
                }
            }

            $levels[$style] = $nearest === null ? 1 : $this->cap($learned[$nearest]);
        }

        return $levels;
    }

    /**
     * @return array{float, int} font size and boldness, compared in this order
     */
    private function rankOf(string $styleKey): array
    {
        [$size, $bold] = explode('|', $styleKey);

        return [(float) $size, (int) $bold];
    }

    /**
     * @param array<int, int> $anchoredLevels
     *
     * @return array<string, int> style key => the most common level of the anchored headings in that style
     */
    private function levelsLearnedFromAnchoredHeadings(StructureDraft $draft, array $anchoredLevels): array
    {
        $countsByStyle = [];

        foreach ($anchoredLevels as $index => $level) {
            $style = $draft->items[$index]->line?->styleKey() ?? '';
            $countsByStyle[$style][$level] = ($countsByStyle[$style][$level] ?? 0) + 1;
        }

        $learned = [];
        foreach ($countsByStyle as $style => $counts) {
            $bestLevel = null;
            foreach ($counts as $level => $count) {
                if ($bestLevel === null || $count > $counts[$bestLevel] || ($count === $counts[$bestLevel] && $level < $bestLevel)) {
                    $bestLevel = $level;
                }
            }
            $learned[$style] = (int) $bestLevel;
        }

        return $learned;
    }

    /**
     * @param array<int, int> $levels         item index => level, ascending by index
     * @param array<int, int> $anchoredLevels
     *
     * @return list<FlowItem>
     */
    private function replaceByHeadings(StructureDraft $draft, array $levels, array $anchoredLevels): array
    {
        $groups = $this->groupWrappedHeadings($draft, $levels, $anchoredLevels);
        $anchors = new AnchorGenerator();

        $headingAt = [];
        $swallowed = [];
        foreach ($groups as $group) {
            $text = $this->joinedText($draft, $group['indexes']);
            $first = $group['indexes'][0];
            $firstItem = $draft->items[$first];
            $lines = array_values(array_filter(array_map(static fn(int $index): ?LayoutLine => $draft->items[$index]->line, $group['indexes'])));
            $bounds = $lines === [] ? null : FlowBounds::around($lines);
            $headingAt[$first] = FlowItem::ofBlock(TextBlock::heading($text, $group['level'], $anchors->anchorFor($text)), $firstItem->pageIndex, $firstItem->pageHeight, $bounds, $firstItem->printedPage);

            foreach (array_slice($group['indexes'], 1) as $index) {
                $swallowed[$index] = true;
            }
        }

        $items = [];
        foreach ($draft->items as $index => $item) {
            if (isset($swallowed[$index])) {
                continue;
            }

            $items[] = $headingAt[$index] ?? $item;
        }

        return $items;
    }

    /**
     * @param non-empty-list<int> $indexes
     */
    private function joinedText(StructureDraft $draft, array $indexes): string
    {
        $text = null;
        foreach ($indexes as $index) {
            $lineText = $draft->items[$index]->line->text ?? '';
            $text = $text === null ? $lineText : $this->lineJoiner->join($text, $lineText);
        }

        return (string) $text;
    }

    /**
     * An unnumbered, unbookmarked heading line that directly follows a heading line in the same style is the second
     * line of that heading.
     *
     * @param array<int, int> $levels
     * @param array<int, int> $anchoredLevels
     *
     * @return list<array{indexes: non-empty-list<int>, level: int}>
     */
    private function groupWrappedHeadings(StructureDraft $draft, array $levels, array $anchoredLevels): array
    {
        $groups = [];

        foreach ($levels as $index => $level) {
            $lastGroup = array_key_last($groups);

            if ($lastGroup !== null && !isset($anchoredLevels[$index]) && $this->continuesHeading($draft, $groups[$lastGroup]['indexes'], $index)) {
                $groups[$lastGroup]['indexes'][] = $index;
                continue;
            }

            $groups[] = ['indexes' => [$index], 'level' => $level];
        }

        return $groups;
    }

    /**
     * @param non-empty-list<int> $headingIndexes
     */
    private function continuesHeading(StructureDraft $draft, array $headingIndexes, int $index): bool
    {
        $previousIndex = $headingIndexes[array_key_last($headingIndexes)];
        $previous = $draft->items[$previousIndex];
        $current = $draft->items[$index];

        if ($index !== $previousIndex + 1 || $previous->pageIndex !== $current->pageIndex || $previous->line === null || $current->line === null) {
            return false;
        }

        return $previous->line->styleKey() === $current->line->styleKey()
            && $current->line->top - $previous->line->top <= self::WRAPPED_LINE_DISTANCE * $previous->line->height;
    }

    private function cap(int $level): int
    {
        return max(1, min(TextBlock::MAX_HEADING_LEVEL, $level));
    }
}
