<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutRun;

/**
 * Takes the glosses out of the text: short notes in the margin beside the body text, on its right or, in bound reports, on
 * its left. MarginGlossFinder says what a gloss is; the stage cuts the gloss runs off their lines, joins the lines of one
 * gloss and puts it, as a margin note (MarginNotePlacing), before the paragraph it stands beside.
 *
 * The block goes before the first line of the paragraph the gloss begins beside, over a page break too (the note then takes
 * the page of that line, so the order of the pages holds). Where that paragraph starts is decided by ParagraphStarts, the
 * definition ParagraphBuilder uses, on the lines without their glosses and with the measures of those lines, so that no
 * paragraph is torn that the builder keeps whole.
 *
 * @internal Stage of the standard profile; the class is not part of the public API.
 */
final class MarginGlossExtractor implements OrderedStage
{
    private readonly MarginGlossFinder $finder;

    public function __construct(LineJoiner $lineJoiner)
    {
        $this->finder = new MarginGlossFinder($lineJoiner);
    }

    /**
     * Takes the glosses out of the lines before any stage reads them, and after the page numbers are gone.
     */
    public function runsAfter(): array
    {
        return [PageNumberRemover::class];
    }

    public function runsBefore(): array
    {
        return [HeadingDetector::class, TableOfContentsDetector::class, FootnoteExtractor::class, TableDetector::class, ParagraphBuilder::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $glosses = $this->finder->findAll($draft);

        if ($glosses === []) {
            return $draft;
        }

        [$kept, $starts] = $this->measureParagraphStarts($draft, $glosses);
        $notesBefore = $this->placeNotes($draft->items, $glosses, $starts);

        return $draft->withItems(MarginNotePlacing::insert($kept, $notesBefore))->withLinesOfMarginNotes($this->collectLinesOf($glosses, $draft->items));
    }

    /**
     * @param list<MarginGloss> $glosses
     * @param list<FlowItem>    $items
     *
     * @return list<FlowItem> the lines of the glosses, each without the text beside it
     */
    private function collectLinesOf(array $glosses, array $items): array
    {
        $lines = [];

        foreach ($glosses as $gloss) {
            foreach ($gloss->linesWithoutGloss as $position => $rest) {
                $line = $items[$position]->line;
                $glossRuns = array_values(array_filter($line->runs ?? [], static fn(LayoutRun $run): bool => !in_array($run, $rest->runs ?? [], true)));

                // Always so: MarginGlossFinder takes no line without a run of the gloss.
                if ($line !== null && $glossRuns !== []) {
                    $lines[] = $items[$position]->withRewrittenLine(RestOfALine::of($line, $glossRuns));
                }
            }
        }

        return $lines;
    }

    /**
     * The stages that find the headings run after this one, so a heading is a line here: the line after a lead-in or a heading
     * starts a paragraph (StyleChangeStarts), which ParagraphStarts does not know within a page.
     *
     * @param list<MarginGloss> $glosses
     *
     * @return array{0: array<int, FlowItem>, 1: array<int, true>} the items without the glosses by their position in the flow,
     *         and the positions of the lines that start a paragraph then
     */
    private function measureParagraphStarts(StructureDraft $draft, array $glosses): array
    {
        $kept = $this->withoutGlosses($draft->items, $glosses);
        $stripped = $draft->withItems(array_values($kept));
        $pageEdges = BodyEdges::ofPages($draft->items, RegionLines::collectPositionsByPage($draft->items));
        $leadIns = StyleChangeStarts::find($kept, $pageEdges);
        $starts = ParagraphStarts::find($kept, LinePitches::of($stripped), ParagraphStarts::findUsualLineWidthPerPage($stripped->items), $leadIns, $draft->emptiedPages());

        return [$kept, $starts];
    }

    /**
     * @param list<FlowItem>    $items
     * @param list<MarginGloss> $glosses
     *
     * @return array<int, FlowItem> the items by their position in the flow, with the lines cut; a line that was only gloss is gone
     */
    private function withoutGlosses(array $items, array $glosses): array
    {
        $kept = $items;

        foreach ($glosses as $gloss) {
            foreach ($gloss->linesWithoutGloss as $position => $line) {
                if ($line === null) {
                    unset($kept[$position]);
                } else {
                    $kept[$position] = $items[$position]->withRewrittenLine($line);
                }
            }
        }

        return $kept;
    }

    /**
     * @param list<FlowItem>    $items
     * @param list<MarginGloss> $glosses
     * @param array<int, true>  $starts  the positions of the lines that start a paragraph
     *
     * @return array<int, list<FlowItem>> the position of a paragraph start => the notes that stand before it
     */
    private function placeNotes(array $items, array $glosses, array $starts): array
    {
        $notesBefore = [];

        foreach ($glosses as $gloss) {
            $start = MarginNotePlacing::findParagraphStart($gloss->firstPosition, $starts);
            $notesBefore[$start][] = MarginNotePlacing::noteAt($items[$start], $gloss->text);
        }

        return $notesBefore;
    }
}
