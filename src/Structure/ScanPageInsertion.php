<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\ScanPages;
use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;

/**
 * Puts the plain text of the scan pages into a document structured from the rest of the layout: each run of
 * consecutive scan pages is reflowed as one text (a paragraph goes on over a page break of the scan), its spans are
 * built as on the plain text path, and its blocks go before the first block, other than a footnote, that starts on a
 * later page; when there is none, after the last block that is no footnote (footnotes stay at the end). Blocks without
 * a page are passed over in the search for the place. The title of the document stays.
 *
 * The blocks of the scan pages get the spans of the plain text path (InlineSpanBuilder): no page reference links, as on
 * the plain path. Vector regions of scan pages are kept in the layout (PdfLayout::withoutTheContentOfPages), so a
 * graphic hint of a scan page is possible.
 *
 * The structurer does not know that the scan pages were emptied: a paragraph of the layout that has no sentence end
 * before a run of scan pages may be continued on the page after the run, and the scan blocks then stand after the
 * whole paragraph. Neither corpus has such a case (every run in them stands after a sentence end or at the end).
 *
 * @internal Part of the conversion, not part of the public API.
 */
final readonly class ScanPageInsertion
{
    public function __construct(private TextReflower $reflower, private InlineSpanBuilder $spanBuilder) {}

    /**
     * The document with the blocks of the scan pages, and the text their reflow removed (page numbers, running lines).
     */
    public function insertInto(Document $document, ScanPages $scanPages): DocumentWithRemovedTexts
    {
        if ($scanPages->isEmpty()) {
            return new DocumentWithRemovedTexts($document, []);
        }

        $blocks = $document->blocks;
        $removedTexts = [];
        foreach ($scanPages->runs() as $run) {
            $reflowed = $this->reflower->reflowPages($run);
            $place = self::findPlaceOfARunEndingOnPage($blocks, (int) array_key_last($run));
            array_splice($blocks, $place, 0, $this->spanBuilder->document($reflowed->document)->blocks);
            $removedTexts = [...$removedTexts, ...$reflowed->removedTexts];
        }

        return new DocumentWithRemovedTexts(new Document($document->title, $blocks), $removedTexts);
    }

    /**
     * @param list<TextBlock> $blocks
     *
     * @return int the index of the first block, other than a footnote, that starts after the page; else the index after
     *             the last block that is no footnote
     */
    private static function findPlaceOfARunEndingOnPage(array $blocks, int $lastPdfPage): int
    {
        $afterTheLastBlockOfText = 0;
        foreach ($blocks as $index => $block) {
            if ($block->kind === BlockKind::Footnote) {
                continue;
            }
            if ($block->pdfPage !== null && $block->pdfPage > $lastPdfPage) {
                return $index;
            }
            $afterTheLastBlockOfText = $index + 1;
        }

        return $afterTheLastBlockOfText;
    }
}
