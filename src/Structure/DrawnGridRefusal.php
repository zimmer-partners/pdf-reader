<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * Why a drawn grid is no table of DrawnGridTableDetector.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
enum DrawnGridRefusal
{
    /** No two enclosed cells side by side that share a border both hold text: boxes, a column of lines, an empty grid. */
    case NoTextSideBySide;

    /** The standing bars of a chart lie on the grid lines across. */
    case FillOnALine;

    /** A line down ends beside a line of text, on no other line: a timetable, whose lines join the times of a train. */
    case LineEndsBesideText;

    /** The grid holds a single line of text, and one piece of it lies over several sides of cells: lines between the letters of a word. */
    case TextOverSeveralSides;

    /** A side of a cell lies in a text, and nothing tells which words stand on which side of it (RunAcrossCells::hasAnUnclearSide()). */
    case UnclearSideInAText;

    /** A text of a cell has words outside the frame: the tinted parts of a formula, whose signs stand beside them. */
    case TextOverTheFrame;

    /** A picture or a chart stands in the grid (GridGeometry::holdsAGraphic()). */
    case HoldsAGraphic;

    /** The page is a double page; no reader of tables looks at one. */
    case Spread;

    /** Today's reading takes text of the grid for the text of a graphic. */
    case TextOfAGraphic;

    /**
     * A heading stands in a cell that HeadingsInDrawnGrids has not opened, because the grid is no table with the text of its
     * headings: the table would lack it, and the headings would stand behind the table.
     */
    case HoldsAHeading;

    /** A stage before has taken text of a cell out of the flow, as a note in the margin or a footnote: the cell would lack it. */
    case TextTakenOut;

    /**
     * A drawn row holds several rows of the text that cannot be parted: the cell that names them reaches over the next drawn
     * row too, or its cells hold several amounts beside a label with more lines or fewer (JoinedGridRows).
     */
    case RowsJoinedInACell;

    /** The text of a cell goes on in the grid of the next page, or comes from the one of the page before (DrawnGridContinuation). */
    case GoesOnOverAPageBreak;

    /** A stage before has made a table, or a table of contents, that stands over a cell of the grid. */
    case TouchedByATable;

    /** The grid gives a single row of text, and nothing says that this row is a table: a frame around a title (SingleRowGrid). */
    case SingleRow;

    /** The number of a heading that fits the numbered headings around the grid stands in a cell: the outline would lack a section (NumberedHeadings). */
    case HoldsASection;

    /**
     * A line down to the end of the first paragraph of the document stands in the grid (BeginningOfADocument): TitleExtractor
     * takes the title from that paragraph, and it finds none in a table.
     */
    case BeginsTheDocument;

    /** The grid stands in a cell of another one that is a table, also of one that goes on over a page break: it is the text of that cell. */
    case InACellOfATable;
}
