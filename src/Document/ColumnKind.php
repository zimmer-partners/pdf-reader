<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * What a column of a table holds, as far as the finished cells show it: running text, amounts, percentages, years,
 * references to notes or account numbers. A column that meets no rule is text.
 */
enum ColumnKind: string
{
    case Text = 'text';
    case Amount = 'amount';
    case Percent = 'percent';
    case Year = 'year';
    case Reference = 'reference';
    case Account = 'account';

    /**
     * Amounts, percentages and years are the columns of values (numbers that are compared and read as numbers).
     */
    public function holdsValues(): bool
    {
        return $this === self::Amount || $this === self::Percent || $this === self::Year;
    }
}
