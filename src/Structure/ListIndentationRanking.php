<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * How ListDetector ranks the indentation of the markers of a list into levels: PerList ranks all items of a list
 * together (the reading of release 1.0.0); PerPage ranks each page of the list on its own and keeps the margin of an
 * earlier page where items stand at an indentation that page had (for documents whose margins alternate from page to
 * page).
 */
enum ListIndentationRanking: string
{
    case PerList = 'per-list';
    case PerPage = 'per-page';
}
