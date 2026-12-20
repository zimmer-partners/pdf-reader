<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordBag;

/**
 * The words of one state of a document for the word measure: of the plain text of pdftotext, of a layout, of a draft
 * between the stages and of a finished document, each with the pages the words stand on.
 *
 * The worker of the corpus comparison loads this file against old git states, so it reads every object of the state
 * duck-typed (public properties through `get_object_vars`, kinds through their string value) and uses no class of the
 * library but `PdfReader\Completeness`. A property a state does not have counts as empty.
 *
 * A footnote marker is written as its printed number glued to the word before it ("Statistik3"), whether the state keeps
 * it as a zero-width span or as a placeholder in the text, so every state counts the same word as pdftotext. Once the
 * footnote extractor ran, a span target or placeholder holds the number of the note in the whole document; the note's
 * block holds both numbers (`number` and `marker`), so a draft or document writes the printed marker of the note with
 * that number. Before the extractor there are no notes and a placeholder holds the printed number already; after it no
 * placeholder holds a printed number (an unclaimed marker becomes plain digits, headings and tables of contents lose
 * theirs, a margin gloss never has one). A number that two notes share, or that no note has, is written as it is.
 *
 * The list of removed text of a state (`->removedTexts`, from the release that brought it) is read the same way: each
 * entry as a listed entry, a plain array, so the measure never depends on the classes of the state.
 *
 * @phpstan-type ListedEntry array{page: int, text: string, reason: string, isLoss: bool}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class StateWords
{
    private const FORM_FEED = "\f";
    private const PLACEHOLDER_PATTERN = '/\x{E000}(\d+)\x{E001}/u';
    private const UNKNOWN_PAGE = 0;
    private const PAGE_OF_THE_TITLE = 1;

    /** The pages of the recorded pdftotext output (split at form feeds; an empty last piece is no page). */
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

    /** The lines of every page of a layout (object with ->pages[]->lines[]->text). */
    public static function ofLayout(object $layout): WordBag
    {
        $textsByPage = [];

        foreach (self::listOf(self::propertiesOf($layout), 'pages') as $index => $page) {
            foreach (self::listOf(self::propertiesOf($page), 'lines') as $line) {
                $textsByPage[$index + 1][] = self::lineText($line);
            }
        }

        return self::bagOf($textsByPage);
    }

    /**
     * The list of removed text of a layout, a draft or the result of the plain text path, null when the object has no
     * such list (a state from before it). An entry is read from ->pdfPage (int), ->text (string) and ->reason (an object
     * with the string ->value and isLoss(): bool); an entry of other types is skipped.
     *
     * @return list<ListedEntry>|null
     */
    public static function removedTextsOf(object $holder): ?array
    {
        $properties = self::propertiesOf($holder);

        if (!array_key_exists('removedTexts', $properties)) {
            return null;
        }

        $entries = [];

        foreach (self::listOf($properties, 'removedTexts') as $removedText) {
            $entry = self::listedEntryOf($removedText);

            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * The words of listed entries on their pages, footnote placeholders written as their numbers (as the lines of a
     * layout).
     *
     * @param list<ListedEntry> $entries
     */
    public static function ofRemovedTexts(array $entries): WordBag
    {
        $textsByPage = [];

        foreach ($entries as $entry) {
            $textsByPage[$entry['page']][] = self::withPlaceholdersAsNumbers($entry['text'], []);
        }

        return self::bagOf($textsByPage);
    }

    /** The lines and blocks of the items of a draft and its title (->items[] with ->line, ->block, ->pageIndex; ->title). */
    public static function ofDraft(object $draft): WordBag
    {
        $properties = self::propertiesOf($draft);
        $textsByPage = self::titleTexts($properties);
        $items = self::listOf($properties, 'items');
        $markerByNumber = self::collectPrintedMarkersByNumber(array_values(array_filter(
            array_map(static fn(object $item): mixed => self::propertiesOf($item)['block'] ?? null, $items),
            is_object(...),
        )));

        foreach ($items as $item) {
            $itemProperties = self::propertiesOf($item);
            $pageIndex = $itemProperties['pageIndex'] ?? null;
            $pageOfTheItem = is_int($pageIndex) ? $pageIndex + 1 : self::UNKNOWN_PAGE;
            $line = $itemProperties['line'] ?? null;
            $block = $itemProperties['block'] ?? null;

            if (is_object($line)) {
                $textsByPage[$pageOfTheItem][] = self::lineText($line, $markerByNumber);
            }

            if (is_object($block)) {
                $textsByPage[self::pdfPageOf($block) ?? $pageOfTheItem][] = self::textOfBlock($block, $markerByNumber);
            }
        }

        return self::bagOf($textsByPage);
    }

    /** The title and the blocks of a finished document (->title, ->blocks[]). */
    public static function ofDocument(object $document): WordBag
    {
        $properties = self::propertiesOf($document);
        $textsByPage = self::titleTexts($properties);
        $blocks = self::listOf($properties, 'blocks');
        $markerByNumber = self::collectPrintedMarkersByNumber($blocks);

        foreach ($blocks as $block) {
            $textsByPage[self::pdfPageOf($block) ?? self::UNKNOWN_PAGE][] = self::textOfBlock($block, $markerByNumber);
        }

        return self::bagOf($textsByPage);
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
    private static function collectPrintedMarkersByNumber(array $blocks): array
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

    /** @return ListedEntry|null null when a field is missing or of another type */
    private static function listedEntryOf(object $removedText): ?array
    {
        $properties = self::propertiesOf($removedText);
        $page = $properties['pdfPage'] ?? null;
        $text = $properties['text'] ?? null;
        $reason = $properties['reason'] ?? null;

        if (!is_int($page) || !is_string($text) || !is_object($reason) || !is_callable([$reason, 'isLoss'])) {
            return null;
        }

        $value = self::propertiesOf($reason)['value'] ?? null;
        $isLoss = $reason->isLoss();

        if (!is_string($value) || !is_bool($isLoss)) {
            return null;
        }

        return ['page' => $page, 'text' => $text, 'reason' => $value, 'isLoss' => $isLoss];
    }

    /** @param array<int, string> $markerByNumber */
    private static function lineText(object $line, array $markerByNumber = []): string
    {
        return self::withPlaceholdersAsNumbers(self::stringOf(self::propertiesOf($line), 'text'), $markerByNumber);
    }

    /** @param array<int, string> $markerByNumber */
    private static function withPlaceholdersAsNumbers(string $text, array $markerByNumber): string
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

    /** @param array<int, string> $markerByNumber */
    private static function printedMarkerOf(string $number, array $markerByNumber): string
    {
        if (!ctype_digit($number)) {
            return $number;
        }

        return $markerByNumber[(int) $number] ?? $number;
    }

    /** The PDF page of a block when it has one (the property came with schema 2). */
    private static function pdfPageOf(object $block): ?int
    {
        $page = self::propertiesOf($block)['pdfPage'] ?? null;

        return is_int($page) ? $page : null;
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<int, list<string>>
     */
    private static function titleTexts(array $properties): array
    {
        $title = $properties['title'] ?? null;

        return is_string($title) ? [self::PAGE_OF_THE_TITLE => [$title]] : [];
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

    /** @return array<string, mixed> the public properties */
    private static function propertiesOf(object $object): array
    {
        return get_object_vars($object);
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
