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
        $repeatedLines = RepeatedLines::of($draft);

        $kept = [];
        foreach ($draft->items as $item) {
            if ($item->line !== null && HeaderFooterZone::contains($item)) {
                $text = $item->line->text;

                if (preg_match($this->pageNumberPattern, $text) === 1 || $repeatedLines->includes($text)) {
                    continue;
                }

                if (HeaderFooterZone::isInFooter($item) && $this->endsInAPageNumberOfItsOwn($item->line)) {
                    continue;
                }
            }

            $kept[] = $item;
        }

        return $draft->withItems($kept);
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
}
