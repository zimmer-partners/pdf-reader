<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TextBlock;

/**
 * Takes the glosses out of the text: short notes in the margin beside the body text, on its right or, in bound reports, on
 * its left. MarginGlossFinder says what a gloss is; the stage cuts the gloss runs off their lines, joins the lines of one
 * gloss and puts it, as a custom block of the kind TextBlock::MARGIN_NOTE, before the paragraph it stands beside.
 *
 * The block goes before the first line of the paragraph the gloss begins beside, over a page break too (the note then takes
 * the page of that line, so the order of the pages holds). Where that paragraph starts is decided by ParagraphStarts, the
 * definition ParagraphBuilder uses, on the lines without their glosses and with the measures of those lines, so that no
 * paragraph is torn that the builder keeps whole.
 *
 * @internal Stage of the standard profile; the class is not part of the public API.
 */
final class MarginGlossExtractor implements StructureStage
{
    private readonly MarginGlossFinder $finder;

    public function __construct(LineJoiner $lineJoiner)
    {
        $this->finder = new MarginGlossFinder($lineJoiner);
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $glosses = $this->finder->findAll($draft);

        if ($glosses === []) {
            return $draft;
        }

        [$kept, $starts] = $this->measureParagraphStarts($draft, $glosses);
        $notesBefore = $this->placeNotes($draft->items, $glosses, $starts);

        $items = [];
        foreach ($draft->items as $position => $item) {
            foreach ($notesBefore[$position] ?? [] as $note) {
                $items[] = $note;
            }

            if (isset($kept[$position])) {
                $items[] = $kept[$position];
            }
        }

        return $draft->withItems($items);
    }

    /**
     * @param list<MarginGloss> $glosses
     *
     * @return array{0: array<int, FlowItem>, 1: array<int, true>} the items without the glosses by their position in the flow,
     *         and the positions of the lines that start a paragraph then
     */
    private function measureParagraphStarts(StructureDraft $draft, array $glosses): array
    {
        $kept = $this->withoutGlosses($draft->items, $glosses);
        $stripped = $draft->withItems(array_values($kept));
        $starts = ParagraphStarts::find($kept, LinePitches::of($stripped), ParagraphStarts::findUsualLineWidthPerPage($stripped->items));

        return [$kept, $starts + $this->findStartsByStyleChange($kept)];
    }

    /**
     * The stages that find the headings run after this one, so a heading is a line here: the line after a line of another
     * size or weight (a heading, a bold lead-in) starts a paragraph, which ParagraphStarts does not know within a page.
     *
     * @param array<int, FlowItem> $kept
     *
     * @return array<int, true>
     */
    private function findStartsByStyleChange(array $kept): array
    {
        $starts = [];
        $previous = null;

        foreach ($kept as $position => $item) {
            if ($previous !== null && $item->line !== null && $previous->line !== null && $previous->line->styleKey() !== $item->line->styleKey()) {
                $starts[$position] = true;
            }

            $previous = $item;
        }

        return $starts;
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
            $start = $this->findParagraphStart($gloss->firstPosition, $starts);
            $atStart = $items[$start];
            $notesBefore[$start][] = FlowItem::ofBlock(TextBlock::custom(TextBlock::MARGIN_NOTE, $gloss->text), $atStart->pageIndex, $atStart->pageHeight, null, $atStart->printedPage);
        }

        return $notesBefore;
    }

    /**
     * @param array<int, true> $starts
     */
    private function findParagraphStart(int $firstPosition, array $starts): int
    {
        for ($position = $firstPosition; $position >= 0; --$position) {
            if (isset($starts[$position])) {
                return $position;
            }
        }

        return $firstPosition;
    }
}
