<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * How the text of a table cell is aligned: amounts and numbers to the right, everything else to the left.
 */
enum CellAlignment: string
{
    case Left = 'left';
    case Right = 'right';
}
