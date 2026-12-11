<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\RunningRows;

/**
 * The lines in the header or footer zone that appear on enough pages to count as running: on at least three pages and
 * on at least a quarter of all pages, because a document merged from several PDFs carries the header of its first part
 * only. Lines that differ only in digits ("Seite 2/16", "Seite 3/16") count as the same line.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class RepeatedLines
{
    private const MIN_REPEATING_PAGES = RunningRows::MIN_PAGES;
    private const MIN_REPEATING_SHARE = RunningRows::MIN_SHARE_OF_PAGES;

    /**
     * @param array<string, array<int, true>> $pagesByKey  for every line in a zone the pages it appears on
     * @param array<string, array<int, true>> $pagesByText the same for the exact text (case aside), digits included
     */
    private function __construct(
        private array $pagesByKey,
        private array $pagesByText,
        private int $minimumPages,
    ) {}

    public static function of(StructureDraft $draft): self
    {
        $pagesByKey = [];
        $pagesByText = [];
        $pageCount = $draft->pageCount;
        $zone = ZoneOfLine::of($draft);

        foreach ($draft->items as $item) {
            $pageCount = max($pageCount, $item->pageIndex + 1);

            if ($item->line !== null && $zone->contains($item)) {
                $pagesByKey[self::keyOf($item->line->text)][$item->pageIndex] = true;
                $pagesByText[mb_strtolower($item->line->text)][$item->pageIndex] = true;
            }
        }

        return new self($pagesByKey, $pagesByText, max(self::MIN_REPEATING_PAGES, (int) ceil(self::MIN_REPEATING_SHARE * $pageCount)));
    }

    public function includes(string $text): bool
    {
        return count($this->pagesByKey[self::keyOf($text)] ?? []) >= $this->minimumPages;
    }

    /**
     * The same text, digits included, stands in a zone on enough pages: a number that does not change from page to page
     * is no page number ("Anhang 2").
     */
    public function includesExactly(string $text): bool
    {
        return count($this->pagesByText[mb_strtolower($text)] ?? []) >= $this->minimumPages;
    }

    /**
     * Lines that differ only in digits and case have the same key.
     */
    public static function keyOf(string $text): string
    {
        return RunningRows::keyOfText($text);
    }
}
