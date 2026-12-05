<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Profile\Conventions;

/**
 * Removes what is printed on every page and does not belong to the text: page numbers and running headers or footers.
 * Only lines in the top or bottom zone of a page are considered.
 *
 * A note that shares its line with the page number at the foot of a page ("Publiziert am ... auf: grosserrat.bs.ch" left
 * of "Seite 1/8" on the first page of a letter) goes with it: it is part of the footer and would otherwise land in the
 * middle of a paragraph that continues on the next page.
 *
 * A header counts as running when it appears on at least three pages and on at least a quarter of all pages, because a
 * document merged from several PDFs carries the header of its first part only.
 */
final class RunningHeaderRemover implements StructureStage
{
    private const ZONE_SHARE = 0.12;
    private const MIN_REPEATING_PAGES = 3;
    private const MIN_REPEATING_SHARE = 0.25;

    private readonly string $pageNumberPattern;
    /** A page number that cannot be anything else: with the page word. "14 / 21" can be two tram lines in a table. */
    private readonly string $labelledPageNumberPattern;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->pageNumberPattern = $conventions->pageNumberPattern();
        $this->labelledPageNumberPattern = $conventions->labelledPageNumberPattern();
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $pagesByKey = $this->pagesOfRepeatedLines($draft);
        $pageCount = $this->pageCount($draft);
        $minimumPages = max(self::MIN_REPEATING_PAGES, (int) ceil(self::MIN_REPEATING_SHARE * $pageCount));

        $kept = [];
        foreach ($draft->items as $item) {
            if ($item->line !== null && $this->isInHeaderOrFooterZone($item)) {
                $text = $item->line->text;

                if (preg_match($this->pageNumberPattern, $text) === 1 || count($pagesByKey[$this->repetitionKey($text)] ?? []) >= $minimumPages) {
                    continue;
                }

                if ($this->isInFooterZone($item) && $this->endsInAPageNumberOfItsOwn($item->line)) {
                    continue;
                }
            }

            $kept[] = $item;
        }

        return $draft->withItems($kept);
    }

    /**
     * @return array<string, array<int, true>> for every line in a zone the pages it appears on
     */
    private function pagesOfRepeatedLines(StructureDraft $draft): array
    {
        $pagesByKey = [];

        foreach ($draft->items as $item) {
            if ($item->line !== null && $this->isInHeaderOrFooterZone($item)) {
                $pagesByKey[$this->repetitionKey($item->line->text)][$item->pageIndex] = true;
            }
        }

        return $pagesByKey;
    }

    private function isInHeaderOrFooterZone(FlowItem $item): bool
    {
        $line = $item->line;

        if ($line === null || $item->pageHeight <= 0.0) {
            return false;
        }

        return $line->top < self::ZONE_SHARE * $item->pageHeight || $this->isInFooterZone($item);
    }

    private function isInFooterZone(FlowItem $item): bool
    {
        $line = $item->line;

        return $line !== null && $item->pageHeight > 0.0 && $line->top + $line->height > (1 - self::ZONE_SHARE) * $item->pageHeight;
    }

    /**
     * The last piece of the line stands apart and is a page number with the word "Seite".
     */
    private function endsInAPageNumberOfItsOwn(LayoutLine $line): bool
    {
        if ($line->runs === [] || count($line->runs) < 2) {
            return false;
        }

        return preg_match($this->labelledPageNumberPattern, trim($line->runs[array_key_last($line->runs)]->text)) === 1;
    }

    /**
     * The page count of the layout, so that trailing pages without text count; at least the pages that carry items.
     */
    private function pageCount(StructureDraft $draft): int
    {
        $pageCount = $draft->pageCount;

        foreach ($draft->items as $item) {
            $pageCount = max($pageCount, $item->pageIndex + 1);
        }

        return $pageCount;
    }

    /**
     * Lines that differ only in digits ("Seite 2/16", "Seite 3/16") count as the same line.
     */
    private function repetitionKey(string $text): string
    {
        return (string) preg_replace('/\d+/u', '0', mb_strtolower($text));
    }
}
