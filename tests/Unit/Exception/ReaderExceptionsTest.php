<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Exception;

use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TooManyPagesException;
use PHPUnit\Framework\TestCase;

final class ReaderExceptionsTest extends TestCase
{
    public function testTooManyPagesNamesTheCountAndTheLimitAndKeepsThem(): void
    {
        $exception = new TooManyPagesException(120, 100);

        self::assertSame(120, $exception->pageCount);
        self::assertSame(100, $exception->maxPages);
        self::assertSame('The PDF has 120 pages, the limit is 100.', $exception->getMessage());
    }

    public function testNoTextExplainsThatTheDocumentIsProbablyAScan(): void
    {
        self::assertSame('The PDF holds too little text, it is probably a scan.', (new NoTextException())->getMessage());
    }
}
