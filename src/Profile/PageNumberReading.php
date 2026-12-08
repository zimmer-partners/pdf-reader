<?php

declare(strict_types=1);

namespace PdfReader\Profile;

/**
 * How page numbers and running headers are found: NumberingScheme (the standard since 1.4.0) first finds the numbering
 * scheme of the document (the offset between PDF page and printed number, restarts, alternating sides, double-page
 * spreads) and removes page numbers and running headers on that basis.
 *
 * Pattern removes lines in the header and footer zone that look like a page number or that repeat on many pages (the
 * reading of release 1.0.0). It is the old reading, kept only for semantic versioning, and is removed in 2.0.
 */
enum PageNumberReading: string
{
    case Pattern = 'pattern';
    case NumberingScheme = 'numbering-scheme';
}
