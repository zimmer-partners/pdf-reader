<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PdfLayout;
use PdfReader\Document\Document;
use PdfReader\Profile\Profile;

/**
 * Runs the stages over the layout of a PDF and returns the blocks that are left.
 *
 * @internal Used by PdfReader to run the stages of a profile, not part of the public API.
 */
final class DocumentStructurer
{
    private readonly InlineSpanBuilder $spanBuilder;
    private readonly PageReferenceLinker $pageReferences;
    private readonly TableSemantics $tableSemantics;

    /**
     * @param list<StructureStage> $stages in the order they run
     */
    public function __construct(private readonly array $stages, ?InlineSpanBuilder $spanBuilder = null, ?PageReferenceLinker $pageReferences = null, ?TableSemantics $tableSemantics = null)
    {
        $this->spanBuilder = $spanBuilder ?? new InlineSpanBuilder();
        $this->pageReferences = $pageReferences ?? new PageReferenceLinker();
        $this->tableSemantics = $tableSemantics ?? new TableSemantics();
    }

    public static function forProfile(Profile $profile): self
    {
        return new self($profile->stages, new InlineSpanBuilder($profile->conventions), new PageReferenceLinker($profile->conventions), new TableSemantics($profile->conventions));
    }

    public function structure(PdfLayout $layout): Document
    {
        return $this->structureWithRemovedTexts($layout)->document;
    }

    /**
     * Structures the layout as structure() does and keeps the list of removed text: the entries of the layout reader,
     * followed by those the stages appended, in the order of the removals, and last the rotated lines that no stage took.
     */
    public function structureWithRemovedTexts(PdfLayout $layout): DocumentWithRemovedTexts
    {
        $draft = StructureDraft::fromLayout($layout);

        foreach ($this->stages as $stage) {
            $draft = $stage->apply($draft);
        }

        $draft = new UnreadRotatedText()->apply($draft);

        $blocks = [];
        foreach ($draft->items as $item) {
            if ($item->block !== null) {
                // Hints and footnotes are made without the printed page: a page with one number gives it to them.
                $printedPage = $item->printedPage ?? $this->onlyNumberOfPage($layout, $item->pageIndex);
                $blocks[] = $item->block->onPage($item->block->pdfPage ?? $item->pageIndex + 1, $printedPage === null ? null : (string) $printedPage);
            }
        }

        $document = $this->tableSemantics->document($this->pageReferences->document($this->spanBuilder->document(new Document($draft->title, $blocks))));

        return new DocumentWithRemovedTexts($document, $draft->removedTexts);
    }

    private function onlyNumberOfPage(PdfLayout $layout, int $pageIndex): ?int
    {
        $numbers = $layout->pageNumberingScheme?->numbersOfPage($pageIndex)->expectedNumbers ?? [];

        return count($numbers) === 1 ? $numbers[0] : null;
    }
}
