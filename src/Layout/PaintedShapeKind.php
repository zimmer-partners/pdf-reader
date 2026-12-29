<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What a PaintedShape is.
 *
 * @internal Helper of the vector graphics reader, not part of the public API.
 */
enum PaintedShapeKind
{
    /** A thin horizontal or vertical line: a stroke, or a filled shape as thin as one. */
    case Line;

    /** A filled rectangle that is no line. */
    case Fill;

    /** A placed raster image. */
    case Image;
}
