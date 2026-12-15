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

    /**
     * @param list<StructureStage> $stages in the order they run
     */
    public function __construct(private readonly array $stages, ?InlineSpanBuilder $spanBuilder = null, ?PageReferenceLinker $pageReferences = null)
    {
        $this->spanBuilder = $spanBuilder ?? new InlineSpanBuilder();
        $this->pageReferences = $pageReferences ?? new PageReferenceLinker();
    }

    public static function forProfile(Profile $profile): self
    {
        return new self($profile->stages, new InlineSpanBuilder($profile->conventions), new PageReferenceLinker($profile->conventions));
    }

    public function structure(PdfLayout $layout): Document
    {
        $draft = StructureDraft::fromLayout($layout);

        foreach ($this->stages as $stage) {
            $draft = $stage->apply($draft);
        }

        $blocks = [];
        foreach ($draft->items as $item) {
            if ($item->block !== null) {
                $blocks[] = $item->block->onPage($item->block->pdfPage ?? $item->pageIndex + 1, $item->printedPage === null ? null : (string) $item->printedPage);
            }
        }

        return $this->pageReferences->document($this->spanBuilder->document(new Document($draft->title, $blocks)));
    }
}
