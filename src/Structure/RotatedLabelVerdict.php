<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * What becomes of a rotated label: the reason why it stays out of the text, or that it is read as a margin note.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
enum RotatedLabelVerdict
{
    /** The label of a graphic, as its upright labels are. */
    case InsideAGraphic;
    /** The value on a bar. */
    case WithoutALetter;
    /** One of the labels of an axis or of the turned heads of a table. */
    case InARowOfLabels;
    /** The title of an axis or the source line of a chart. */
    case BesideAGraphic;
    case Read;
}
