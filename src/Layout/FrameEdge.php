<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The edge of a page where running lines stand: the top (a header) or the bottom (a footer).
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
enum FrameEdge
{
    case Top;
    case Bottom;
}
