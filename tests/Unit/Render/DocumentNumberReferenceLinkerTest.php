<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\ReferenceLinker;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PHPUnit\Framework\TestCase;

final class DocumentNumberReferenceLinkerTest extends TestCase
{
    public function testIsAReferenceLinker(): void
    {
        self::assertInstanceOf(ReferenceLinker::class, new DocumentNumberReferenceLinker());
    }

    public function testLinksADocumentNumberToItsWebView(): void
    {
        self::assertSame('/read/23.5123.01', (new DocumentNumberReferenceLinker())->buildLinkTargetForReference('23.5123.01'));
    }

    public function testLinksABusinessNumberToItsSearchPage(): void
    {
        self::assertSame('/15.5030', (new DocumentNumberReferenceLinker())->buildLinkTargetForReference('15.5030'));
    }

    public function testMatchesDocumentAndBusinessNumbersOnly(): void
    {
        $pattern = '~' . (new DocumentNumberReferenceLinker())->providePatternOfReferences() . '~u';

        self::assertSame(1, preg_match($pattern, 'siehe 23.5123.01.'));
        self::assertSame(1, preg_match($pattern, 'siehe 15.5030'));
        self::assertSame(0, preg_match($pattern, 'am 12.03.2024'));
    }
}
