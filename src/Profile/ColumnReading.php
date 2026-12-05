<?php

declare(strict_types=1);

namespace PdfReader\Profile;

/**
 * How the layout reader finds text columns: Splitter cuts a row at a gutter that looks like the gutter of running text
 * (the reading of release 1.0.0); Measured measures the columns of each page region first and cuts only where it
 * measured text columns.
 */
enum ColumnReading: string
{
    case Splitter = 'splitter';
    case Measured = 'measured';
}
