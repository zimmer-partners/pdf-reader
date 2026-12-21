<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Pins the public API: semantic versioning covers every type that is not marked @internal. A new class in src/ fails
 * this test until it is either marked @internal in its class docblock or added to the public list below.
 */
final class PublicApiTest extends TestCase
{
    private const PUBLIC_TYPES = [
        // Facade
        'PdfReader\PdfReader',
        'PdfReader\ReaderSettings',
        'PdfReader\OpenedPdf',
        // Exceptions
        'PdfReader\Exception\NoTextException',
        'PdfReader\Exception\PdfFileNotReadableException',
        'PdfReader\Exception\PdfSourceException',
        'PdfReader\Exception\PdfTooLargeException',
        'PdfReader\Exception\TextExtractionFailedException',
        'PdfReader\Exception\TooManyPagesException',
        // Document model
        'PdfReader\Document\BlockKind',
        'PdfReader\Document\CellAlignment',
        'PdfReader\Document\CellValue',
        'PdfReader\Document\ColumnKind',
        'PdfReader\Document\Document',
        'PdfReader\Document\FootnoteMarker',
        'PdfReader\Document\InlineSpan',
        'PdfReader\Document\InlineSpanKind',
        'PdfReader\Document\TableCell',
        'PdfReader\Document\TableRow',
        'PdfReader\Document\TextBlock',
        'PdfReader\Document\TocEntry',
        // Profile and the stages
        'PdfReader\Profile\Profile',
        'PdfReader\Profile\Conventions',
        'PdfReader\Profile\ReferenceRule',
        'PdfReader\Structure\StructureStage',
        'PdfReader\Structure\OrderedStage',
        'PdfReader\Structure\StructureDraft',
        'PdfReader\Structure\FlowItem',
        'PdfReader\Structure\FlowBounds',
        'PdfReader\Structure\FigureHintInserter',
        'PdfReader\Structure\FootnoteExtractor',
        'PdfReader\Structure\HeadingDetector',
        'PdfReader\Structure\ListDetector',
        'PdfReader\Structure\ParagraphBuilder',
        'PdfReader\Structure\QuoteDetector',
        'PdfReader\Structure\TableDetector',
        'PdfReader\Structure\TableOfContentsDetector',
        'PdfReader\Structure\TitleExtractor',
        'PdfReader\Structure\VectorFigureStage',
        // Layout data that the stages and the extractor exchange
        'PdfReader\Layout\LayoutLine',
        'PdfReader\Layout\LayoutPage',
        'PdfReader\Layout\LayoutRun',
        'PdfReader\Layout\OutlineEntry',
        'PdfReader\Layout\PageSize',
        'PdfReader\Layout\PdfImage',
        'PdfReader\Layout\PdfLayout',
        'PdfReader\Layout\VectorRegion',
        'PdfReader\Layout\VectorRegionScan',
        // Poppler
        'PdfReader\Poppler\PdfTextExtractor',
        'PdfReader\Poppler\PopplerLimits',
        'PdfReader\Poppler\PopplerPdfTextExtractor',
        'PdfReader\Poppler\TimeBudget',
        // Renderers
        'PdfReader\Render\Renderer',
        'PdfReader\Render\JsonRenderer',
        'PdfReader\Render\HtmlRenderer',
        'PdfReader\Render\MarkdownRenderer',
        'PdfReader\Render\PlainTextRenderer',
        'PdfReader\Render\Labels',
        // Reading report
        'PdfReader\Report\FallbackCause',
        'PdfReader\Report\PageLoss',
        'PdfReader\Report\ReadingPath',
        'PdfReader\Report\ReadingReport',
        'PdfReader\Report\UncheckedCause',
        'PdfReader\Report\WordCheck',
        // Cache
        'PdfReader\Cache\CacheKey',
        'PdfReader\Cache\CachePurger',
        'PdfReader\Cache\PurgeReport',
        'PdfReader\Cache\FileParseCache',
        'PdfReader\Cache\ParseCache',
        // Corpus extension points
        'PdfReader\Corpus\CorpusCommand',
        'PdfReader\Corpus\FilePdfSource',
        'PdfReader\Corpus\PdfSource',
        'PdfReader\Corpus\UrlPdfSource',
    ];

    public function testNoPublicTypeIsMarkedInternal(): void
    {
        $markedInternal = [];
        foreach (self::PUBLIC_TYPES as $typeName) {
            self::assertTrue(
                class_exists($typeName) || interface_exists($typeName) || enum_exists($typeName),
                "The public type $typeName does not exist any more: remove it from PUBLIC_TYPES (a removal is a breaking change).",
            );
            if ($this->isMarkedInternal($typeName)) {
                $markedInternal[] = $typeName;
            }
        }

        self::assertSame([], $markedInternal, 'These types are in the public list but marked @internal: decide which is right.');
    }

    public function testEveryOtherTypeIsMarkedInternal(): void
    {
        $unclassified = [];
        foreach ($this->findTypesInSource() as $typeName) {
            if (!in_array($typeName, self::PUBLIC_TYPES, true) && !$this->isMarkedInternal($typeName)) {
                $unclassified[] = $typeName;
            }
        }

        self::assertSame(
            [],
            $unclassified,
            'Unclassified types: add each to PUBLIC_TYPES in this test or mark its class docblock with @internal and a reason.',
        );
    }

    private function isMarkedInternal(string $typeName): bool
    {
        $docComment = (new \ReflectionClass($typeName))->getDocComment();

        return $docComment !== false && str_contains($docComment, '@internal');
    }

    /**
     * @return list<class-string>
     */
    private function findTypesInSource(): array
    {
        $sourceDirectory = dirname(__DIR__, 2) . '/src';
        $typeNames = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($sourceDirectory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relativePath = substr($file->getPathname(), strlen($sourceDirectory) + 1, -strlen('.php'));
            $typeName = 'PdfReader\\' . str_replace('/', '\\', $relativePath);
            if (class_exists($typeName) || interface_exists($typeName) || enum_exists($typeName)) {
                $typeNames[] = $typeName;
            }
        }
        sort($typeNames);

        return $typeNames;
    }
}
