<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Where on the page a page number stands.
 *
 * @internal Helper of the page number analysis, not part of the public API.
 */
enum PageNumberZone: string
{
    case Header = 'header';
    case Footer = 'footer';
}
