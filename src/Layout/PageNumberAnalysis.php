<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Profile\Conventions;

/**
 * Finds the page numbering scheme of a document from the fragments in the header and footer zone of its pages: above and below
 * the text frame of the page (see {@see TextFrames}); a page without a frame has no zone and no candidate.
 *
 * A page number is never invented. Every fragment in a zone whose text has the form of a page number (with the
 * conventions of the profile: "12", "Seite 12", "12/40", "Seite1/10", or digits with gaps such as "1 0") is a
 * candidate. A candidate says: "the number of my page is n". With the slot of its page (the pages of the document
 * counted from 0, a double-page spread as two) it gives an offset, printed number minus slot minus one. Candidates of
 * a document that share an offset are a section: pages that count on in the same way; a restart of the count is a new
 * offset and so a new section. Everything that does not fit its section (the 0 in a table cell in the footer) is
 * dropped and never forces an offset. A section needs several pages that agree and covers its pages without a
 * number too (a page that is only a picture); two sections that claim the same pages with nearly the same support are
 * not clear, and those pages have no page numbering scheme; two counts that are drawn one over the other on the same pages are one count
 * (the number drawn last is visible, the other is covered). The form of the number may change inside one count (one
 * section per zone, the pages between two sections of one offset are bridged). All numbers are pixels at the zoom pdftohtml is run with or shares; they
 * are the starting point of version 1 and are tuned only against the reference of pages.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class PageNumberAnalysis
{
    /** Pages of a section that carry a number, at least: three agree by chance only rarely. */
    private const MIN_NUMBERED_PAGES = 3;

    /** Two pages are enough when the text carries the page word: "Seite 1/2" cannot be anything else. */
    private const MIN_NUMBERED_PAGES_WITH_PAGE_WORD = 2;

    /** Pages without a number between two pages with one before the section ends (the budget report has runs of 3 and 8). */
    private const MAX_PAGES_WITHOUT_NUMBER_IN_SECTION = 12;

    /** Of the pages from the first to the last numbered one, at least this share carries a number. */
    private const MIN_SHARE_OF_NUMBERED_PAGES = 0.5;

    /** The middle fifth of the width of a page is the centre, left and right of it are the sides. */
    private const CENTER_BAND_START = 0.4;
    private const CENTER_BAND_END = 0.6;

    /** Another section that claims pages of a section with at least this share of its support makes both unclear. */
    private const MIN_SHARE_OF_RIVAL_TO_BE_UNCLEAR = 0.8;

    private readonly string $formPattern;
    private readonly ?string $gappedDigitsPattern;
    private readonly string $dashedPattern;
    private readonly ColumnAnalysis $columnAnalysis;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $digits = '\d{1,' . $conventions->maxPageNumberDigits . '}';
        $of = implode('|', array_map(Conventions::quote(...), $conventions->pageOfWords));
        $this->formPattern = '/^(?:(?<word>' . Conventions::quote($conventions->pageWord) . ')\s*)?(?<number>' . $digits . ')(?:\s*(?:' . $of . ')\s*(?<count>' . $digits . '))?$/u';
        $this->dashedPattern = '/^(?<dash>' . implode('|', array_map(Conventions::quote(...), $conventions->pageNumberDashes)) . ')\s*(?<number>' . $digits . ')\s*\\k<dash>$/u';
        $this->gappedDigitsPattern = $conventions->maxPageNumberDigits >= 2 ? '/^\d(?:\s\d){1,' . ($conventions->maxPageNumberDigits - 1) . '}$/u' : null;
        $this->columnAnalysis = new ColumnAnalysis($conventions);
    }

    /**
     * @param list<PageFragments> $pages the pages of one document
     * @param TextFrames $textFrames the text frames of the same pages: the zones are the parts of the page outside the frame
     */
    public function analyse(array $pages, TextFrames $textFrames): PageNumberingScheme
    {
        $gutters = $this->columnAnalysis->findSpreadGutters($pages);
        $slotsOfPages = $this->countSlotsOfPages($gutters);
        $candidates = [];

        foreach ($pages as $pageIndex => $page) {
            foreach ($this->findCandidatesOfPage($page, $pageIndex, $slotsOfPages[$pageIndex], $gutters[$pageIndex], $textFrames) as $mark) {
                $candidates[] = [$mark, $pageIndex];
            }
        }

        $sections = $this->bridgeGaps($this->decideConflicts($this->buildSections($candidates)), $candidates);

        return $this->buildPageNumberingScheme($sections, count($pages), $slotsOfPages, $gutters);
    }

    /**
     * @param list<float|null> $gutters
     *
     * @return list<int> the first slot of every page
     */
    private function countSlotsOfPages(array $gutters): array
    {
        $firstSlots = [];
        $slotCount = 0;

        foreach ($gutters as $gutter) {
            $firstSlots[] = $slotCount;
            $slotCount += $gutter === null ? 1 : 2;
        }

        return $firstSlots;
    }

    /**
     * @return list<PageNumberMark>
     */
    private function findCandidatesOfPage(PageFragments $page, int $pageIndex, int $firstSlot, ?float $gutterX, TextFrames $textFrames): array
    {
        $candidates = [];

        foreach ($page->fragments as $fragmentIndex => $fragment) {
            $zone = $this->findZoneOf($fragment, $pageIndex, $textFrames);
            $form = $zone === null ? null : $this->readForm($fragment->text);

            if ($zone === null || $form === null) {
                continue;
            }

            $center = ($fragment->left + $fragment->right) / 2;
            $isInRightHalf = $gutterX !== null && $center >= $gutterX;
            $halfLeft = $isInRightHalf ? (float) $gutterX : 0.0;
            $halfRight = $gutterX !== null && !$isInRightHalf ? $gutterX : $page->width;

            $candidates[] = new PageNumberMark(
                $form['number'],
                $form['count'],
                $form['isLabelled'],
                $zone,
                $this->findSideIn($center, $halfLeft, $halfRight),
                $firstSlot + ($isInRightHalf ? 1 : 0),
                $fragmentIndex,
                $fragment->top,
                $fragment->left,
                $fragment->right,
                $fragment->height,
            );
        }

        return $candidates;
    }

    private function findZoneOf(TextFragment $fragment, int $pageIndex, TextFrames $textFrames): ?PageNumberZone
    {
        if ($textFrames->isInHeaderZone($pageIndex, $fragment->top, $fragment->height)) {
            return PageNumberZone::Header;
        }

        return $textFrames->isInFooterZone($pageIndex, $fragment->top, $fragment->height) ? PageNumberZone::Footer : null;
    }

    private function findSideIn(float $center, float $left, float $right): PageNumberSide
    {
        $share = ($center - $left) / max($right - $left, 1.0);

        return match (true) {
            $share < self::CENTER_BAND_START => PageNumberSide::Left,
            $share > self::CENTER_BAND_END => PageNumberSide::Right,
            default => PageNumberSide::Center,
        };
    }

    /**
     * @return array{number: int, count: int|null, isLabelled: bool}|null null when the text is no page number
     */
    private function readForm(string $text): ?array
    {
        $normalised = (string) preg_replace('/^\s+|\s+$/u', '', (string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));

        if (preg_match($this->formPattern, $normalised, $matches) === 1) {
            $number = (int) $matches['number'];
            $count = isset($matches['count']) && $matches['count'] !== '' ? (int) $matches['count'] : null;

            // "14 / 7" is no page of a count: a table cell or two tram lines.
            return $number < 1 || ($count !== null && $count < $number) ? null : ['number' => $number, 'count' => $count, 'isLabelled' => ($matches['word'] ?? '') !== ''];
        }

        // "- 35 -" as the landscape pages of a synopsis print it: only a page number is set between two equal dashes.
        if (preg_match($this->dashedPattern, $normalised, $matches) === 1 && (int) $matches['number'] >= 1) {
            return ['number' => (int) $matches['number'], 'count' => null, 'isLabelled' => false];
        }

        if ($this->gappedDigitsPattern !== null && preg_match($this->gappedDigitsPattern, $normalised) === 1) {
            return ['number' => (int) str_replace(' ', '', $normalised), 'count' => null, 'isLabelled' => false];
        }

        return null;
    }

    /**
     * @param list<array{PageNumberMark, int}> $candidates
     *
     * @return list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}>
     */
    private function buildSections(array $candidates): array
    {
        $candidatesOfOffset = [];

        foreach ($candidates as $candidate) {
            $candidatesOfOffset[$candidate[0]->offset()][] = $candidate;
        }

        $sections = [];

        foreach ($candidatesOfOffset as $candidatesOfSection) {
            foreach ($this->splitIntoRuns($candidatesOfSection) as $run) {
                array_push($sections, ...$this->buildSectionsOfRun($run));
            }
        }

        return $sections;
    }

    /**
     * A run whose numbers stand in the footer first and in the header later (a synopsis that turns to landscape pages)
     * has a section per zone. Sections of one run that claim the same pages are the same count seen twice: the one with
     * the most numbered pages wins, the others (a stray number of a table in the other zone) are dropped.
     *
     * @param list<array{PageNumberMark, int}> $run candidates that share an offset
     *
     * @return list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}>
     */
    private function buildSectionsOfRun(array $run): array
    {
        $sections = [];

        foreach (array_unique(array_map(static fn(array $candidate): string => $candidate[0]->zone->value, $run)) as $zone) {
            $section = $this->buildSectionOfRun($run, $zone);

            if ($section !== null) {
                $sections[] = $section;
            }
        }

        usort($sections, static fn(array $first, array $second): int => [$second['section']->numberedPageCount, $first['section']->firstPageIndex] <=> [$first['section']->numberedPageCount, $second['section']->firstPageIndex]);
        $accepted = [];

        foreach ($sections as $section) {
            if (!$this->overlapsAny($section['section'], array_map(static fn(array $other): PageNumberSection => $other['section'], $accepted))) {
                $accepted[] = $section;
            }
        }

        return $accepted;
    }

    /**
     * Cuts the candidates of one offset where more than MAX_PAGES_WITHOUT_NUMBER_IN_SECTION pages follow without one.
     *
     * @param list<array{PageNumberMark, int}> $candidates
     *
     * @return list<list<array{PageNumberMark, int}>>
     */
    private function splitIntoRuns(array $candidates): array
    {
        usort($candidates, static fn(array $first, array $second): int => [$first[1], $first[0]->slot] <=> [$second[1], $second[0]->slot]);

        $runs = [];
        $run = [];
        $lastPageIndex = null;

        foreach ($candidates as $candidate) {
            if ($lastPageIndex !== null && $candidate[1] - $lastPageIndex > self::MAX_PAGES_WITHOUT_NUMBER_IN_SECTION + 1) {
                $runs[] = $run;
                $run = [];
            }

            $run[] = $candidate;
            $lastPageIndex = $candidate[1];
        }

        if ($run !== []) {
            $runs[] = $run;
        }

        return $runs;
    }

    /**
     * Keeps of the candidates of a run those that stand in the zone and agree on the count and the sides of the numbers,
     * one per slot, and makes a section of them when enough pages remain.
     *
     * @param list<array{PageNumberMark, int}> $run
     *
     * @return array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}|null
     */
    private function buildSectionOfRun(array $run, string $zone): ?array
    {
        $run = array_values(array_filter($run, static fn(array $candidate): bool => $candidate[0]->zone->value === $zone));

        $count = $this->findMostFrequent(array_values(array_map(static fn(array $candidate): string => (string) $candidate[0]->pageCount, array_filter($run, static fn(array $candidate): bool => $candidate[0]->pageCount !== null))));
        $run = array_values(array_filter($run, static fn(array $candidate): bool => $candidate[0]->pageCount === null || (string) $candidate[0]->pageCount === $count));

        $sideOfEvenSlots = $this->findMostFrequentSide($run, 0);
        $sideOfOddSlots = $this->findMostFrequentSide($run, 1);
        $run = array_values(array_filter($run, static fn(array $candidate): bool => $candidate[0]->side === ($candidate[0]->slot % 2 === 0 ? $sideOfEvenSlots : $sideOfOddSlots)));
        $run = $this->keepOneCandidatePerSlot($run);

        // The run is ordered by slot, so its pages are ordered too.
        $first = $run[0][1] ?? null;
        $last = $run[count($run) - 1][1] ?? null;
        $pageIndexes = array_values(array_unique(array_map(static fn(array $candidate): int => $candidate[1], $run)));

        if ($first === null || $last === null || !$this->hasEnoughNumberedPages($run, $pageIndexes, $last - $first + 1)) {
            return null;
        }

        return [
            'section' => new PageNumberSection($first, $last, $run[0][0]->offset(), $count === null ? null : (int) $count, PageNumberZone::from($zone), $sideOfEvenSlots, $sideOfOddSlots, count($pageIndexes)),
            'marks' => $run,
            'covered' => [],
        ];
    }

    /**
     * @param list<array{PageNumberMark, int}> $run
     * @param list<int>                        $pageIndexes the pages with a number
     * @param int                              $spanInPages the pages from the first to the last numbered one
     */
    private function hasEnoughNumberedPages(array $run, array $pageIndexes, int $spanInPages): bool
    {
        $isLabelled = array_filter($run, static fn(array $candidate): bool => !$candidate[0]->isLabelled) === [];
        $minimum = $isLabelled ? self::MIN_NUMBERED_PAGES_WITH_PAGE_WORD : self::MIN_NUMBERED_PAGES;

        return count($pageIndexes) >= $minimum && count($pageIndexes) / $spanInPages >= self::MIN_SHARE_OF_NUMBERED_PAGES;
    }

    /**
     * The side most numbers of the slots of one parity stand on; when two sides tie, the side most numbers of the whole
     * run stand on wins (a section of numbers on one side is the common case).
     *
     * @param list<array{PageNumberMark, int}> $run
     */
    private function findMostFrequentSide(array $run, int $slotParity): ?PageNumberSide
    {
        $countsOfParity = [];
        $countsOfRun = [];

        foreach ($run as $candidate) {
            $side = $candidate[0]->side->value;
            $countsOfRun[$side] = ($countsOfRun[$side] ?? 0) + 1;

            if ($candidate[0]->slot % 2 === $slotParity) {
                $countsOfParity[$side] = ($countsOfParity[$side] ?? 0) + 1;
            }
        }

        $best = null;

        foreach ($countsOfParity as $side => $count) {
            $score = [$count, $countsOfRun[$side] ?? 0];

            if ($best === null || $score > $best[1]) {
                $best = [$side, $score];
            }
        }

        return $best === null ? null : PageNumberSide::from((string) $best[0]);
    }

    /**
     * @param list<string> $values
     *
     * @return string|null the value that occurs most often, the first one of them in alphabetical order when several do; null for no values
     */
    private function findMostFrequent(array $values): ?string
    {
        if ($values === []) {
            return null;
        }

        $counts = array_count_values($values);
        ksort($counts);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * Of several candidates for one slot (a number drawn twice, a table cell next to the number) the one that lies
     * closest to the middle of the vertical positions of all candidates wins.
     *
     * @param list<array{PageNumberMark, int}> $candidates
     *
     * @return list<array{PageNumberMark, int}>
     */
    private function keepOneCandidatePerSlot(array $candidates): array
    {
        if ($candidates === []) {
            return [];
        }

        $tops = array_map(static fn(array $candidate): float => $candidate[0]->top, $candidates);
        sort($tops);
        $medianTop = $tops[intdiv(count($tops), 2)];
        $bestOfSlot = [];

        foreach ($candidates as $candidate) {
            $slot = $candidate[0]->slot;

            if (!isset($bestOfSlot[$slot]) || abs($candidate[0]->top - $medianTop) < abs($bestOfSlot[$slot][0]->top - $medianTop)) {
                $bestOfSlot[$slot] = $candidate;
            }
        }

        ksort($bestOfSlot);

        return array_values($bestOfSlot);
    }

    /**
     * The section with the most numbered pages wins the pages it claims. A section that claims pages of a section
     * that has nearly as much support is not clear: both go, and so does everything that claims their pages later.
     *
     * @param list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}> $sections
     *
     * @return list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}> in the order of the pages
     */
    private function decideConflicts(array $sections): array
    {
        usort($sections, static fn(array $first, array $second): int => [$second['section']->numberedPageCount, $first['section']->firstPageIndex] <=> [$first['section']->numberedPageCount, $second['section']->firstPageIndex]);

        $accepted = [];
        $blockedRanges = [];

        foreach ($sections as $candidate) {
            $section = $candidate['section'];

            if ($this->overlapsAny($section, $blockedRanges)) {
                continue;
            }

            $rivalIndex = $this->findOverlappingIndex($section, $accepted);

            if ($rivalIndex === null) {
                $accepted[] = $candidate;
            } elseif ($this->isDrawnOverTheSame($candidate, $accepted[$rivalIndex])) {
                array_splice($accepted, $rivalIndex, 1, [$this->coverTheEarlier($candidate, $accepted[$rivalIndex])]);
            } elseif ($section->numberedPageCount >= self::MIN_SHARE_OF_RIVAL_TO_BE_UNCLEAR * $accepted[$rivalIndex]['section']->numberedPageCount) {
                $blockedRanges[] = $accepted[$rivalIndex]['section'];
                $blockedRanges[] = $section;
                unset($accepted[$rivalIndex]);
                $accepted = array_values($accepted);
            }
        }

        usort($accepted, static fn(array $first, array $second): int => $first['section']->firstPageIndex <=> $second['section']->firstPageIndex);

        return $accepted;
    }

    /**
     * Pages between two sections that count on with the same offset belong to them: the form of the number changed
     * there (a synopsis prints "34" at the foot of its first landscape page and "- 35 -" at the head of the others).
     * A candidate on such a page that has the expected number is kept whatever zone and side it stands on; the pages
     * count as pages without a number otherwise. Only up to MAX_PAGES_WITHOUT_NUMBER_IN_SECTION pages are bridged.
     *
     * @param list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}> $sections in the order of the pages
     * @param list<array{PageNumberMark, int}>                                                $candidates
     *
     * @return list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}>
     */
    private function bridgeGaps(array $sections, array $candidates): array
    {
        $bridged = [];

        foreach ($sections as $entry) {
            $previous = $bridged === [] ? null : $bridged[count($bridged) - 1]['section'];
            $gap = $previous === null ? 0 : $entry['section']->firstPageIndex - $previous->lastPageIndex - 1;

            if ($previous !== null && $previous->offset === $entry['section']->offset && $gap >= 1 && $gap <= self::MAX_PAGES_WITHOUT_NUMBER_IN_SECTION) {
                $first = $previous->lastPageIndex + 1;
                $last = $entry['section']->firstPageIndex - 1;
                $marks = $this->keepOneCandidatePerSlot(array_values(array_filter($candidates, static fn(array $candidate): bool => $candidate[1] >= $first && $candidate[1] <= $last && $candidate[0]->offset() === $previous->offset)));
                $pageIndexes = array_unique(array_map(static fn(array $candidate): int => $candidate[1], $marks));
                $bridged[] = ['section' => new PageNumberSection($first, $last, $previous->offset, $previous->pageCount, $previous->zone, $previous->sideOfEvenSlots, $previous->sideOfOddSlots, count($pageIndexes)), 'marks' => $marks, 'covered' => []];
            }

            $bridged[] = $entry;
        }

        return $bridged;
    }

    /**
     * Two counts on the same pages in the same zone and on the same sides, where on every page they share the numbers of one count are drawn
     * after those of the other, are a layer over a layer (a page that was laid over the one before it): the last drawn
     * number is the visible one. A count that is drawn first on one page and last on another is not clear.
     *
     * @param array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>} $first
     * @param array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>} $second
     */
    private function isDrawnOverTheSame(array $first, array $second): bool
    {
        if ($first['section']->zone !== $second['section']->zone
            || $first['section']->sideOfEvenSlots !== $second['section']->sideOfEvenSlots
            || $first['section']->sideOfOddSlots !== $second['section']->sideOfOddSlots) {
            return false;
        }

        $order = $this->findDrawingOrder($first, $second);

        return $order !== null && $order['sharedPages'] >= self::MIN_SHARE_OF_RIVAL_TO_BE_UNCLEAR * min($first['section']->numberedPageCount, $second['section']->numberedPageCount);
    }

    /**
     * @param array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>} $first
     * @param array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>} $second
     *
     * @return array{isFirstLater: bool, sharedPages: int}|null null when the counts share no page or are drawn in no one order
     */
    private function findDrawingOrder(array $first, array $second): ?array
    {
        $indexesOfFirst = [];

        foreach ($first['marks'] as [$mark, $pageIndex]) {
            $indexesOfFirst[$pageIndex] = $mark->fragmentIndex;
        }

        $isFirstLater = [];

        foreach ($second['marks'] as [$mark, $pageIndex]) {
            if (isset($indexesOfFirst[$pageIndex])) {
                $isFirstLater[$pageIndex] = $indexesOfFirst[$pageIndex] > $mark->fragmentIndex;
            }
        }

        $sharedPages = count($isFirstLater);

        if ($sharedPages === 0 || count(array_unique($isFirstLater)) !== 1) {
            return null;
        }

        return ['isFirstLater' => reset($isFirstLater), 'sharedPages' => $sharedPages];
    }

    /**
     * @param array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>} $candidate
     * @param array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>} $accepted
     *
     * @return array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>} the count that is drawn last, with the marks of the other as covered
     */
    private function coverTheEarlier(array $candidate, array $accepted): array
    {
        $order = $this->findDrawingOrder($candidate, $accepted);
        [$later, $earlier] = $order !== null && $order['isFirstLater'] ? [$candidate, $accepted] : [$accepted, $candidate];
        $later['covered'] = [...$later['covered'], ...$earlier['marks'], ...$earlier['covered']];

        return $later;
    }

    /**
     * @param list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}> $accepted
     */
    private function findOverlappingIndex(PageNumberSection $section, array $accepted): ?int
    {
        foreach ($accepted as $index => $other) {
            if ($this->overlapsAny($section, [$other['section']])) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<PageNumberSection> $others
     */
    private function overlapsAny(PageNumberSection $section, array $others): bool
    {
        foreach ($others as $other) {
            if ($section->firstPageIndex <= $other->lastPageIndex && $other->firstPageIndex <= $section->lastPageIndex) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{section: PageNumberSection, marks: list<array{PageNumberMark, int}>, covered: list<array{PageNumberMark, int}>}> $sections
     * @param list<int>                                                                       $firstSlotsOfPages
     * @param list<float|null>                                                                $gutters
     */
    private function buildPageNumberingScheme(array $sections, int $pageCount, array $firstSlotsOfPages, array $gutters): PageNumberingScheme
    {
        $numbers = [];

        for ($pageIndex = 0; $pageIndex < $pageCount; $pageIndex++) {
            $numbers[$pageIndex] = new PageNumbers();
        }

        foreach ($sections as $sectionIndex => $entry) {
            $section = $entry['section'];
            $marksOfPages = [];
            $coveredOfPages = [];

            foreach ($entry['marks'] as [$mark, $pageIndex]) {
                $marksOfPages[$pageIndex][] = $mark;
            }

            foreach ($entry['covered'] as [$mark, $pageIndex]) {
                $coveredOfPages[$pageIndex][] = $mark;
            }

            for ($pageIndex = $section->firstPageIndex; $pageIndex <= $section->lastPageIndex; $pageIndex++) {
                $slots = $gutters[$pageIndex] === null ? [$firstSlotsOfPages[$pageIndex]] : [$firstSlotsOfPages[$pageIndex], $firstSlotsOfPages[$pageIndex] + 1];
                $expected = array_map(static fn(int $slot): ?int => $slot + 1 + $section->offset >= 1 ? $slot + 1 + $section->offset : null, $slots);

                $numbers[$pageIndex] = new PageNumbers($marksOfPages[$pageIndex] ?? [], $expected, $sectionIndex, $coveredOfPages[$pageIndex] ?? [], $gutters[$pageIndex]);
            }
        }

        return new PageNumberingScheme(array_map(static fn(array $entry): PageNumberSection => $entry['section'], $sections), array_values($numbers));
    }
}
