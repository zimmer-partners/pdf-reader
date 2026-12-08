<?php

declare(strict_types=1);

namespace PdfReader\Profile;

/**
 * How page numbers and running headers are found: Pattern removes lines in the header and footer zone that look like a
 * page number or that repeat on many pages (the reading of release 1.0.0); Scheme first finds the page number scheme of
 * the document (the offset between PDF page and printed number, restarts, alternating sides, double-page spreads) and
 * removes page numbers and running headers on that basis.
 */
enum PageNumberReading: string
{
    case Pattern = 'pattern';
    case NumberingScheme = 'numbering-scheme';
}
