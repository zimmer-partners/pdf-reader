<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * What a region of a page is: no columns, running text in columns, a table of amounts, a table of text cells (a synopsis:
 * the paragraphs at the same height are the cells of one row), a table of amounts whose complete drawn grid gives the
 * cells, or something the evidence does not decide. Both kinds of
 * table keep their rows whole, but only the rows of an amount table lose their narrow notes in the margin (a narrow cell of
 * a synopsis is a cell); for the column count of the reference of columns both count as a table.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
enum RegionKind: string
{
    case Single = 'single';
    case TextColumns = 'text-columns';
    case Table = 'table';
    case TextCells = 'text-cells';
    case AmountGrid = 'amount-grid';
    case Unclear = 'unclear';
}
