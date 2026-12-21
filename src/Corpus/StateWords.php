<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\DocumentWords;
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
 * The plain text and the finished document are counted by `DocumentWords` (the conversion counts with it, too); this
 * class delegates to it and adds the layout, the drafts between the stages and the list of removed text.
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
    private const UNKNOWN_PAGE = 0;

    /** The pages of the recorded pdftotext output (split at form feeds; an empty last piece is no page). */
    public static function ofPlainText(string $text): WordBag
    {
        return DocumentWords::ofPlainText($text);
    }

    /** The lines of every page of a layout (object with ->pages[]->lines[]->text). */
    public static function ofLayout(object $layout): WordBag
    {
        $textsByPage = [];

        foreach (self::listOf(self::propertiesOf($layout), 'pages') as $index => $page) {
            foreach (self::listOf(self::propertiesOf($page), 'lines') as $line) {
                $textsByPage[$index + 1][] = DocumentWords::lineText($line);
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
            $textsByPage[$entry['page']][] = DocumentWords::withPlaceholdersAsNumbers($entry['text'], []);
        }

        return self::bagOf($textsByPage);
    }

    /**
     * @param list<ListedEntry> $entries
     *
     * @return list<ListedEntry> the loss entries when $isLoss, else the rightful ones
     */
    public static function entriesOfTheKind(array $entries, bool $isLoss): array
    {
        return array_values(array_filter($entries, static fn(array $entry): bool => $entry['isLoss'] === $isLoss));
    }

    /**
     * The lines and blocks of the items of a draft and its title (->items[] with ->line, ->block, ->pageIndex; ->title).
     *
     * A block that runs over two or more page breaks gives the words of a long block, as in a finished document
     * (`DocumentWords::wordsOfLongBlocksInTheFlow`, with the lines and blocks of the items as the flow), so a step that
     * joins lines into such a block loses none of their words. A line is no long block (it never runs on over a page
     * break), but it ends the span of the block before it.
     */
    public static function ofDraft(object $draft): WordBag
    {
        $properties = self::propertiesOf($draft);
        $textsByPage = DocumentWords::titleTextsOf($draft);
        $items = self::listOf($properties, 'items');
        $markerByNumber = DocumentWords::collectPrintedMarkersByNumber(array_values(array_filter(
            array_map(static fn(object $item): mixed => self::propertiesOf($item)['block'] ?? null, $items),
            is_object(...),
        )));

        $flow = [];

        foreach ($items as $item) {
            $itemProperties = self::propertiesOf($item);
            $pageIndex = $itemProperties['pageIndex'] ?? null;
            $pageOfTheItem = is_int($pageIndex) ? $pageIndex + 1 : self::UNKNOWN_PAGE;
            $line = $itemProperties['line'] ?? null;
            $block = $itemProperties['block'] ?? null;

            if (is_object($line)) {
                $text = DocumentWords::lineText($line, $markerByNumber);
                $textsByPage[$pageOfTheItem][] = $text;
                $flow[] = ['page' => self::knownPageOrNull($pageOfTheItem), 'kind' => '', 'text' => $text, 'isLine' => true];
            }

            if (is_object($block)) {
                $page = DocumentWords::pdfPageOf($block) ?? $pageOfTheItem;
                $text = DocumentWords::textOfBlock($block, $markerByNumber);
                $textsByPage[$page][] = $text;
                $flow[] = ['page' => self::knownPageOrNull($page), 'kind' => DocumentWords::kindOfBlock($block), 'text' => $text, 'isLine' => false];
            }
        }

        $wordsOfLongBlocks = DocumentWords::wordsOfLongBlocksInTheFlow($flow);
        unset($flow);

        return self::bagOf($textsByPage)->withWordsOfLongBlocks($wordsOfLongBlocks);
    }

    /** The page, null for the unknown page 0 (an entry without page is no part of the flow of long blocks). */
    private static function knownPageOrNull(int $page): ?int
    {
        return $page === self::UNKNOWN_PAGE ? null : $page;
    }

    /** The title and the blocks of a finished document (->title, ->blocks[]). */
    public static function ofDocument(object $document): WordBag
    {
        return DocumentWords::ofDocument($document);
    }

    /**
     * The text of a block that came from the PDF, footnote markers written as their numbers.
     *
     * @param array<int, string> $markerByNumber number of a note in the document => its printed marker
     */
    public static function textOfBlock(object $block, array $markerByNumber = []): string
    {
        return DocumentWords::textOfBlock($block, $markerByNumber);
    }

    /** The text of a block as the converter counts it to choose the reading path (`TextBlock::readableText()`). */
    public static function readableTextOfBlock(object $block): string
    {
        return DocumentWords::readableTextOfBlock($block);
    }

    /** The kind of a block as its string value ("paragraph"), empty when the block has none. */
    public static function kindOfBlock(object $block): string
    {
        return DocumentWords::kindOfBlock($block);
    }

    /** The PDF page of a block, 0 when it has none (the plain text path, or a state before schema 2). */
    public static function pageOfBlock(object $block): int
    {
        return DocumentWords::pageOfBlock($block);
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
