<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\PageMarks;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;

/**
 * Turns the references to a printed page ("siehe Seite 16", "S. 54 ff.") into spans of the kind page, where the
 * document prints that page: the span covers the whole match and its target is the printed page. A reference to a page
 * that no block opens stays text. Spans that are already there win where they overlap, and a footnote marker inside a
 * match leaves it alone. Headings and tables of contents are not read.
 *
 * @internal Runs at the end of the pipeline after the span builder, not part of the public API.
 */
final readonly class PageReferenceLinker
{
    /** @var list<string> */
    private array $patterns;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->patterns = array_map(static fn(string $pattern): string => '~' . $pattern . '~iu', $conventions->pageReferencePatterns);
    }

    public function document(Document $document): Document
    {
        $pages = array_flip(PageMarks::of($document->blocks));

        if ($pages === []) {
            return $document;
        }

        return new Document($document->title, array_map(fn(TextBlock $block): TextBlock => $this->block($block, $pages), $document->blocks));
    }

    /**
     * @param array<string, int> $pages the printed pages the document opens
     */
    private function block(TextBlock $block, array $pages): TextBlock
    {
        if ($block->kind === BlockKind::Table) {
            $rows = array_map(
                fn(TableRow $row): TableRow => new TableRow(array_map(fn(TableCell $cell): TableCell => $this->cell($cell, $pages), $row->cells), $row->header),
                $block->rows,
            );

            return new TextBlock($block->kind, $block->text, $block->level, $block->anchor, $block->entries, $block->marker, $block->number, $rows, $block->count, $block->quoted, $block->spans, $block->pdfPage, $block->printedPage, $block->rowHeaderColumn, $block->columnKinds, $block->customKind, $block->meta);
        }

        if ($block->kind !== BlockKind::Paragraph && $block->kind !== BlockKind::ListItem && $block->kind !== BlockKind::Footnote && $block->kind !== BlockKind::Custom) {
            return $block;
        }

        $spans = $this->spansWithPages($block->text, $block->spans, $pages);

        return $spans === $block->spans ? $block : new TextBlock($block->kind, $block->text, $block->level, $block->anchor, $block->entries, $block->marker, $block->number, $block->rows, $block->count, $block->quoted, $spans, $block->pdfPage, $block->printedPage, $block->rowHeaderColumn, $block->columnKinds, $block->customKind, $block->meta);
    }

    /**
     * @param array<string, int> $pages
     */
    private function cell(TableCell $cell, array $pages): TableCell
    {
        $spans = $this->spansWithPages($cell->text, $cell->spans, $pages);

        return $spans === $cell->spans ? $cell : new TableCell($cell->text, $cell->alignment, $cell->bold, $cell->italic, $cell->indent, $spans, $cell->colspan, $cell->value, $cell->rowspan);
    }

    /**
     * @param list<InlineSpan>   $spans
     * @param array<string, int> $pages
     *
     * @return list<InlineSpan>
     */
    private function spansWithPages(string $text, array $spans, array $pages): array
    {
        $added = [];

        foreach ($this->patterns as $pattern) {
            if (@preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL) === false) {
                continue;
            }

            foreach ($matches as $match) {
                $page = $match['page'][0] ?? null;

                if ($page === null || !isset($pages[$page])) {
                    continue;
                }

                $start = mb_strlen(substr($text, 0, $match[0][1]));
                $end = $start + mb_strlen((string) $match[0][0]);

                if ($end > $start && !$this->isTaken($start, $end, [...$spans, ...$added])) {
                    $added[] = new InlineSpan($start, $end, InlineSpanKind::Page, $page);
                }
            }
        }

        if ($added === []) {
            return $spans;
        }

        $all = [...$spans, ...$added];
        usort($all, static fn(InlineSpan $first, InlineSpan $second): int => [$first->start, $second->end] <=> [$second->start, $first->end]);

        return $all;
    }

    /**
     * @param list<InlineSpan> $spans
     */
    private function isTaken(int $start, int $end, array $spans): bool
    {
        foreach ($spans as $span) {
            if ($span->kind->isEmphasis()) {
                // Emphasis may contain a page reference or lie inside it; only a partial overlap blocks it.
                $isNested = ($span->start <= $start && $span->end >= $end) || ($start <= $span->start && $end >= $span->end);

                if ($span->start < $end && $span->end > $start && !$isNested) {
                    return true;
                }

                continue;
            }

            if ($span->start < $end && $span->end > $start || $span->start > $start && $span->start < $end) {
                return true;
            }
        }

        return false;
    }
}
