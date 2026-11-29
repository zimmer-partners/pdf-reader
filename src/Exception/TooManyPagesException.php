<?php

declare(strict_types=1);

namespace PdfReader\Exception;

/**
 * The PDF has more pages than ReaderSettings::$maxPages allows.
 */
final class TooManyPagesException extends \RuntimeException
{
    public function __construct(public readonly int $pageCount, public readonly int $maxPages)
    {
        parent::__construct(sprintf('The PDF has %d pages, the limit is %d.', $pageCount, $maxPages));
    }
}
