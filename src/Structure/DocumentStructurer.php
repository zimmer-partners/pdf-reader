<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PdfLayout;
use PdfReader\Document\Document;

/**
 * Runs the stages over the layout of a PDF and returns the blocks that are left.
 */
final class DocumentStructurer
{
    /**
     * @param list<StructureStage> $stages in the order they run
     */
    public function __construct(private readonly array $stages)
    {
    }

    /**
     * The chain of the web view. Features that add structure add their stage here. Stages that need the geometry of the
     * lines (footnotes, tables and lists) run before ParagraphBuilder, which turns the remaining lines into paragraph
     * blocks without positions. FootnoteExtractor runs before TableDetector and ListDetector, so that a numbered footnote
     * is never taken for a list item and markers inside table cells are numbered; QuoteDetector marks the lines of quoted
     * texts right after it (the notes of a quoted text are gone by then); TableDetector runs before ListDetector,
     * so that the lines of a table never become list items or paragraphs. VectorFigureStage runs after TableDetector,
     * whose tables carry their box (a table decides over the drawing around it), and before ListDetector and
     * ParagraphBuilder, so that the labels of a graphic never become list items or paragraphs. FigureHintInserter needs
     * the finished blocks and their pages (it also places the hints of graphics without text), and TitleExtractor the
     * first paragraph.
     */
    public static function standard(): self
    {
        $lineJoiner = new LineJoiner();

        return new self([
            new RunningHeaderRemover(),
            new HeadingDetector(),
            new TableOfContentsDetector(),
            new FootnoteExtractor($lineJoiner),
            new QuoteDetector(),
            new TableDetector(new TableBuilder($lineJoiner)),
            new VectorFigureStage(),
            new ListDetector($lineJoiner),
            new ParagraphBuilder($lineJoiner),
            new FigureHintInserter(new FigureFilter()),
            new TitleExtractor(),
        ]);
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
                $blocks[] = $item->block;
            }
        }

        return new Document($draft->title, $blocks);
    }
}
