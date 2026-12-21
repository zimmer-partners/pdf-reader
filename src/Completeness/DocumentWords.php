<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * The words of a finished document by PDF page and the words of the plain text of pdftotext by page: the two bags the
 * word measure compares, in the conversion and in the corpus tool alike, so both count the same way.
 *
 * The worker of the corpus comparison loads this file against old git states, so it reads every object duck-typed
 * (public properties read one by one, kinds through their string value) and uses no class of the library but
 * its own namespace `PdfReader\Completeness` (as `WordComparison`). A property a state does not have counts as empty.
 *
 * A footnote marker is written as its printed number glued to the word before it ("Statistik3"), whether the state keeps
 * it as a zero-width span or as a placeholder in the text, so every state counts the same word as pdftotext. Once the
 * footnote extractor ran, a span target or placeholder holds the number of the note in the whole document; the note's
 * block holds both numbers (`number` and `marker`), so a document writes the printed marker of the note with that
 * number. A number that two notes share, or that no note has, is written as it is.
 *
 * @internal Used by the conversion (reading report) and the corpus tool.
 */
final class DocumentWords
{
    private const FORM_FEED = "\f";
    private const PLACEHOLDER_PATTERN = '/\x{E000}(\d+)\x{E001}/u';
    private const UNKNOWN_PAGE = 0;
    private const PAGE_OF_THE_TITLE = 1;

    /** The kinds of blocks that stand apart from the reading order of the pages: they say nowhere where a block ends. */
    private const KINDS_OUTSIDE_THE_FLOW = ['footnote', 'figure-hint', 'graphic-hint'];

    /** How many page breaks a block runs over at least to be a long block (one is covered by the neighbouring pages). */
    private const PAGE_BREAKS_OF_A_LONG_BLOCK = 2;

    /** Every property of a document, block, row, cell, contents entry, span or line that the measure reads. */
    private const READ_PROPERTIES = ['blocks', 'title', 'kind', 'text', 'rows', 'cells', 'entries', 'spans', 'marker', 'number', 'pdfPage', 'start', 'target'];

    /** The pages of the pdftotext output (split at form feeds; an empty last piece is no page). */
    public static function ofPlainText(string $text): WordBag
    {
        $pages = explode(self::FORM_FEED, $text);

        if (end($pages) === '') {
            array_pop($pages);
        }

        $textByPage = [];

        foreach ($pages as $index => $page) {
            $textByPage[$index + 1] = $page;
        }

        return WordBag::fromTexts($textByPage);
    }

    /**
     * The title and the blocks of a finished document (->title, ->blocks[]); a block without page is on page 0.
     *
     * A block counts on its start page. A block that runs over two or more page breaks (a long paragraph, a caption glued
     * into a paragraph that starts pages before) is told by the next block in reading order that carries a page and is
     * no footnote and no hint (footnotes stand apart from the flow, and the hint inserter puts a hint after the first
     * block of the next page): when that block starts two or more pages later, the words of the block are also given as
     * words of a long block up to that page (`WordBag::wordsOfLongBlocks()`). The last such block has no next block to
     * say where it ends and gets none; neither does a block whose next block starts on an earlier page (out of order:
     * today only hints, which are left out). A block before a gap of pages without blocks (pages of images) runs on to the
     * next block, although it may end before the gap.
     */
    public static function ofDocument(object $document): WordBag
    {
        $textsByPage = self::titleTextsOf($document);
        $blocks = self::listOf(self::propertiesOf($document), 'blocks');
        $markerByNumber = self::collectPrintedMarkersByNumber($blocks);
        $textsOfBlocks = [];

        foreach ($blocks as $index => $block) {
            $textsOfBlocks[$index] = self::textOfBlock($block, $markerByNumber);
            $textsByPage[self::pageOfBlock($block)][] = $textsOfBlocks[$index];
        }

        $bag = self::bagOf($textsByPage);

        return $bag->withWordsOfLongBlocks(self::wordsOfLongBlocksInTheFlow(self::flowOfBlocks($blocks, $textsOfBlocks)));
    }

    /**
     * The blocks of a document as the flow of wordsOfLongBlocksInTheFlow, one by one (no list of them is kept).
     *
     * @param list<object>       $blocks
     * @param array<int, string> $textsOfBlocks index of a block => its text
     *
     * @return \Generator<int, array{page: ?int, kind: string, text: string, isLine: bool}, mixed, void>
     */
    private static function flowOfBlocks(array $blocks, array $textsOfBlocks): \Generator
    {
        foreach ($blocks as $index => $block) {
            yield ['page' => self::pdfPageOf($block), 'kind' => self::kindOfBlock($block), 'text' => $textsOfBlocks[$index], 'isLine' => false];
        }
    }

    /**
     * The text of a block that came from the PDF, footnote markers written as their numbers.
     *
     * @param array<int, string> $markerByNumber number of a note in the document => its printed marker; a marker whose
     *                                           number is not in it is written as its number
     */
    public static function textOfBlock(object $block, array $markerByNumber = []): string
    {
        $properties = self::propertiesOf($block);

        $text = match (self::kindOf($properties)) {
            'figure-hint', 'graphic-hint' => '',
            'table' => self::textOfTable($properties, $markerByNumber),
            'table-of-contents' => self::textOfTableOfContents($properties),
            'list-item', 'footnote' => self::withMarker($properties, $markerByNumber),
            default => self::textWithMarkers($properties, $markerByNumber),
        };

        return self::withPlaceholdersAsNumbers($text, $markerByNumber);
    }

    /**
     * The text of a block as the converter counts it to choose the reading path (`TextBlock::readableText()`): the text,
     * for a table the texts of its cells; no markers of list items and notes, no titles of contents entries.
     */
    public static function readableTextOfBlock(object $block): string
    {
        $properties = self::propertiesOf($block);

        if (self::kindOf($properties) !== 'table') {
            return self::stringOf($properties, 'text');
        }

        $texts = [];

        foreach (self::listOf($properties, 'rows') as $row) {
            foreach (self::listOf(self::propertiesOf($row), 'cells') as $cell) {
                $texts[] = self::stringOf(self::propertiesOf($cell), 'text');
            }
        }

        return implode(' ', $texts);
    }

    /**
     * The printed marker of every note by its number in the document, from the footnote blocks among the given blocks;
     * a number that two notes share is left out, because its marker is not known.
     *
     * @param list<object> $blocks
     *
     * @return array<int, string> number => printed marker
     */
    public static function collectPrintedMarkersByNumber(array $blocks): array
    {
        $markerByNumber = [];
        $sharedNumbers = [];

        foreach ($blocks as $block) {
            $properties = self::propertiesOf($block);
            $number = $properties['number'] ?? null;
            $marker = $properties['marker'] ?? null;

            if (self::kindOf($properties) !== 'footnote' || !is_int($number) || !is_string($marker)) {
                continue;
            }

            if (isset($markerByNumber[$number]) || isset($sharedNumbers[$number])) {
                $sharedNumbers[$number] = true;
                unset($markerByNumber[$number]);

                continue;
            }

            $markerByNumber[$number] = $marker;
        }

        return $markerByNumber;
    }

    /** The kind of a block as its string value ("paragraph"), empty when the block has none. */
    public static function kindOfBlock(object $block): string
    {
        return self::kindOf(self::propertiesOf($block));
    }

    /** The PDF page of a block, 0 when it has none (the plain text path, or a state before schema 2). */
    public static function pageOfBlock(object $block): int
    {
        return self::pdfPageOf($block) ?? self::UNKNOWN_PAGE;
    }

    /** The PDF page of a block when it has one (the property came with schema 2). */
    public static function pdfPageOf(object $block): ?int
    {
        $page = self::propertiesOf($block)['pdfPage'] ?? null;

        return is_int($page) ? $page : null;
    }

    /**
     * The title of a document or draft (->title) on the page of the title, none when it has no title.
     *
     * @return array<int, list<string>> page => texts
     */
    public static function titleTextsOf(object $holder): array
    {
        $title = self::propertiesOf($holder)['title'] ?? null;

        return is_string($title) ? [self::PAGE_OF_THE_TITLE => [$title]] : [];
    }

    /**
     * The text of a line (->text), footnote placeholders written as printed markers.
     *
     * @param array<int, string> $markerByNumber
     */
    public static function lineText(object $line, array $markerByNumber = []): string
    {
        return self::withPlaceholdersAsNumbers(self::stringOf(self::propertiesOf($line), 'text'), $markerByNumber);
    }

    /**
     * A text with every footnote placeholder written as the printed marker of its note (or its number).
     *
     * @param array<int, string> $markerByNumber
     */
    public static function withPlaceholdersAsNumbers(string $text, array $markerByNumber): string
    {
        $withNumbers = preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            static fn(array $match): string => self::printedMarkerOf($match[1], $markerByNumber),
            $text,
        );

        if ($withNumbers === null) {
            throw new \RuntimeException('The word measure could not write the footnote markers of a text: ' . preg_last_error_msg());
        }

        return $withNumbers;
    }

    /**
     * The words of the long blocks of a flow (see ofDocument): a block whose next entry in the flow that carries a page
     * and is no footnote and no hint starts two or more pages later. The flow is the blocks of a document, or the lines and
     * blocks of a draft (StateWords::ofDraft), in reading order; an entry without page is skipped. A line never runs on
     * over a page break, so it is no long block itself, but it ends the block before it.
     *
     * @param iterable<array{page: ?int, kind: string, text: string, isLine: bool}> $flow the entries in reading order:
     *                                                                                    page, kind of the block (empty
     *                                                                                    for a line), text and whether
     *                                                                                    it is a line of a draft
     *
     * @return array<int, array<int, array<array-key, int>>> start page => the page of the next block => word => count
     */
    public static function wordsOfLongBlocksInTheFlow(iterable $flow): array
    {
        $words = [];
        $previous = null;

        foreach ($flow as $entry) {
            $page = $entry['page'];

            if ($page === null || in_array($entry['kind'], self::KINDS_OUTSIDE_THE_FLOW, true)) {
                continue;
            }

            if ($previous !== null && $page >= $previous['page'] + self::PAGE_BREAKS_OF_A_LONG_BLOCK) {
                foreach (WordSplitter::wordsOf($previous['text']) as $word) {
                    $words[$previous['page']][$page][$word] = ($words[$previous['page']][$page][$word] ?? 0) + 1;
                }
            }

            $previous = $entry['isLine'] ? null : ['page' => $page, 'text' => $entry['text']];
        }

        return $words;
    }

    /**
     * @param array<string, mixed> $properties
     * @param array<int, string>   $markerByNumber
     */
    private static function textOfTable(array $properties, array $markerByNumber): string
    {
        $texts = [];

        foreach (self::listOf($properties, 'rows') as $row) {
            foreach (self::listOf(self::propertiesOf($row), 'cells') as $cell) {
                $texts[] = self::textWithMarkers(self::propertiesOf($cell), $markerByNumber);
            }
        }

        return implode(' ', $texts);
    }

    /** @param array<string, mixed> $properties */
    private static function textOfTableOfContents(array $properties): string
    {
        $texts = [self::stringOf($properties, 'text')];

        foreach (self::listOf($properties, 'entries') as $entry) {
            $texts[] = self::stringOf(self::propertiesOf($entry), 'title');
        }

        return implode(' ', $texts);
    }

    /**
     * @param array<string, mixed> $properties
     * @param array<int, string>   $markerByNumber
     */
    private static function withMarker(array $properties, array $markerByNumber): string
    {
        $marker = $properties['marker'] ?? null;
        $text = self::textWithMarkers($properties, $markerByNumber);

        return is_string($marker) ? $marker . ' ' . $text : $text;
    }

    /**
     * The text with the printed marker of every footnote span written at its place, from the last span to the first.
     *
     * @param array<string, mixed> $properties
     * @param array<int, string>   $markerByNumber
     */
    private static function textWithMarkers(array $properties, array $markerByNumber): string
    {
        $text = self::stringOf($properties, 'text');

        foreach (array_reverse(self::listOf($properties, 'spans')) as $span) {
            $spanProperties = self::propertiesOf($span);
            $start = $spanProperties['start'] ?? null;
            $target = $spanProperties['target'] ?? null;

            if (self::kindOf($spanProperties) === 'footnote' && is_int($start) && is_string($target)) {
                $text = mb_substr($text, 0, $start) . self::printedMarkerOf($target, $markerByNumber) . mb_substr($text, $start);
            }
        }

        return $text;
    }

    /** @param array<int, string> $markerByNumber */
    private static function printedMarkerOf(string $number, array $markerByNumber): string
    {
        if (!ctype_digit($number)) {
            return $number;
        }

        return $markerByNumber[(int) $number] ?? $number;
    }

    /** @param array<string, mixed> $properties the kind as its string value (an enum or, in raw data, a string) */
    private static function kindOf(array $properties): string
    {
        $kind = $properties['kind'] ?? null;

        if ($kind instanceof \BackedEnum) {
            return (string) $kind->value;
        }

        return is_string($kind) ? $kind : '';
    }

    /** @param array<int, list<string>> $textsByPage */
    private static function bagOf(array $textsByPage): WordBag
    {
        return WordBag::fromTexts(array_map(static fn(array $texts): string => implode("\n", $texts), $textsByPage));
    }

    /**
     * The public properties the measure reads (READ_PROPERTIES), those an object has and that are not null. Each is read
     * on its own, not with get_object_vars(): that function leaves a table of all properties on every object it reads,
     * for as long as the object lives (27 MB on the 446 pages of bl-afp, while the conversion holds its document). A
     * property that is not public or not initialised reads as missing, as get_object_vars() leaves it out.
     *
     * @return array<string, mixed>
     */
    private static function propertiesOf(object $object): array
    {
        $properties = [];

        foreach (self::READ_PROPERTIES as $name) {
            $value = $object->{$name} ?? null;

            if ($value !== null) {
                $properties[$name] = $value;
            }
        }

        return $properties;
    }

    /** @param array<string, mixed> $properties */
    private static function stringOf(array $properties, string $name): string
    {
        $value = $properties[$name] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return list<object> the objects of a list property, in their order
     */
    private static function listOf(array $properties, string $name): array
    {
        $value = $properties[$name] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_object(...))) : [];
    }
}
