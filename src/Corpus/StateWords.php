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
 * A footnote marker is written as its number glued to the word before it ("Statistik3"), whether the state keeps it as
 * a zero-width span or as a placeholder in the text, so every state counts the same word.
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

    /** The lines and blocks of the items of a draft and its title (->items[] with ->line, ->block, ->pageIndex; ->title). */
    public static function ofDraft(object $draft): WordBag
    {
        $properties = self::propertiesOf($draft);
        $textsByPage = self::titleTexts($properties);

        foreach (self::listOf($properties, 'items') as $item) {
            $itemProperties = self::propertiesOf($item);
            $pageIndex = $itemProperties['pageIndex'] ?? null;
            $pageOfTheItem = is_int($pageIndex) ? $pageIndex + 1 : self::UNKNOWN_PAGE;
            $line = $itemProperties['line'] ?? null;
            $block = $itemProperties['block'] ?? null;

            if (is_object($line)) {
                $textsByPage[$pageOfTheItem][] = self::lineText($line);
            }

            if (is_object($block)) {
                $textsByPage[self::pdfPageOf($block) ?? $pageOfTheItem][] = self::textOfBlock($block);
            }
        }

        return self::bagOf($textsByPage);
    }

    /** The title and the blocks of a finished document (->title, ->blocks[]). */
    public static function ofDocument(object $document): WordBag
    {
        $properties = self::propertiesOf($document);
        $textsByPage = self::titleTexts($properties);

        foreach (self::listOf($properties, 'blocks') as $block) {
            $textsByPage[self::pdfPageOf($block) ?? self::UNKNOWN_PAGE][] = self::textOfBlock($block);
        }

        return self::bagOf($textsByPage);
    }

    /** The text of a block that came from the PDF, footnote markers written as their numbers. */
    public static function textOfBlock(object $block): string
    {
        $properties = self::propertiesOf($block);

        $text = match (self::kindOf($properties)) {
            'figure-hint', 'graphic-hint' => '',
            'table' => self::textOfTable($properties),
            'table-of-contents' => self::textOfTableOfContents($properties),
            'list-item', 'footnote' => self::withMarker($properties),
            default => self::textWithMarkers($properties),
        };

        return self::withPlaceholdersAsNumbers($text);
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

    /** @param array<string, mixed> $properties */
    private static function textOfTable(array $properties): string
    {
        $texts = [];

        foreach (self::listOf($properties, 'rows') as $row) {
            foreach (self::listOf(self::propertiesOf($row), 'cells') as $cell) {
                $texts[] = self::textWithMarkers(self::propertiesOf($cell));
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

    /** @param array<string, mixed> $properties */
    private static function withMarker(array $properties): string
    {
        $marker = $properties['marker'] ?? null;
        $text = self::textWithMarkers($properties);

        return is_string($marker) ? $marker . ' ' . $text : $text;
    }

    /**
     * The text with the target of every footnote span written at its place, from the last span to the first.
     *
     * @param array<string, mixed> $properties
     */
    private static function textWithMarkers(array $properties): string
    {
        $text = self::stringOf($properties, 'text');

        foreach (array_reverse(self::listOf($properties, 'spans')) as $span) {
            $spanProperties = self::propertiesOf($span);
            $start = $spanProperties['start'] ?? null;
            $target = $spanProperties['target'] ?? null;

            if (self::kindOf($spanProperties) === 'footnote' && is_int($start) && is_string($target)) {
                $text = mb_substr($text, 0, $start) . $target . mb_substr($text, $start);
            }
        }

        return $text;
    }

    private static function lineText(object $line): string
    {
        return self::withPlaceholdersAsNumbers(self::stringOf(self::propertiesOf($line), 'text'));
    }

    private static function withPlaceholdersAsNumbers(string $text): string
    {
        return (string) preg_replace(self::PLACEHOLDER_PATTERN, '$1', $text);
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
