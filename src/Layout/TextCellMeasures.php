<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Measures that the column analysis, the layout reader and the structure stages share when they work on the regions of
 * text cells (a synopsis), so that they cannot drift apart. Pixels are pixels of pdftohtml at its zoom of 1.5.
 *
 * @internal Helper of the layout reader and the structure stages, not part of the public API.
 */
final class TextCellMeasures
{
    /** Left edges this close are the same edge. Measured on the synopsis pages and the corpus of 8 documents; not proved beyond them. */
    public const SAME_EDGE_TOLERANCE_IN_PIXELS = 6.0;

    /** A gap between two paragraphs is more than this many times the usual line gap of its column. Measured on the synopsis pages; not proved beyond them. */
    public const PARAGRAPH_GAP_FACTOR = 1.5;

    /**
     * Paragraphs need room: a table of text cells has columns at least this far apart. The columns of the synopses are 365
     * pixels apart, the 11 columns of a table of stops 70; closer columns are a data grid, which is no table of text cells.
     */
    public const MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS = 150.0;

    /** The top of a line may lie this far above the top of its region: the rows of a region are joined within a few pixels. */
    public const REGION_TOP_TOLERANCE_IN_PIXELS = 3.0;
}
