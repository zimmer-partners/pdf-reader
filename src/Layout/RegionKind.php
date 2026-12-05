<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What a region of a page is: no columns, running text in columns, a table, or something the evidence does not decide.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
enum RegionKind: string
{
    case Single = 'single';
    case TextColumns = 'text-columns';
    case Table = 'table';
    case Unclear = 'unclear';
}
