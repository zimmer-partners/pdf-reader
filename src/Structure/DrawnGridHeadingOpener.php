<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * Gives DrawnGridTableDetector the lines of the headings that stand in the cells of its grids (HeadingsInDrawnGrids).
 *
 * Runs after every other stage that makes tables: a heading ends their tables, and with its lines in the flow they may read
 * less than without them. DrawnGridHeaderRowOpener is the one exception.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridHeadingOpener implements OrderedStage
{
    /**
     * ExplainingListDetector is the last of the other stages that make tables.
     */
    public function runsAfter(): array
    {
        return [ExplainingListDetector::class];
    }

    public function runsBefore(): array
    {
        return [DrawnGridTableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        return HeadingsInDrawnGrids::of($draft)->open();
    }
}
