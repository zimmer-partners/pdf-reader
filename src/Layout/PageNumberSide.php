<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Where in the width of its page (or of its half of a double-page spread) a page number stands.
 *
 * @internal Helper of the page number analysis, not part of the public API.
 */
enum PageNumberSide: string
{
    case Left = 'left';
    case Center = 'center';
    case Right = 'right';
}
