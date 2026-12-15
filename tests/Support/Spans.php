<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\InlineSpanBuilder;

/**
 * Builds blocks and documents the way the pipeline ends: markers and links as spans (renderers no longer detect them).
 */
final class Spans
{
    /** The document number of bs-docs ("23.5123.01"), linked to its web view. */
    public const DOCUMENT_NUMBER_PATTERN = '(?<![\w.\/-])\d{2}\.\d{4}\.\d{2}(?![\w\/-]|\.\d)';

    public static function documentNumbers(): Conventions
    {
        return new Conventions(referencePattern: self::DOCUMENT_NUMBER_PATTERN, referenceUrlTemplate: '/read/{number}');
    }

    public static function of(TextBlock $block, ?Conventions $conventions = null): TextBlock
    {
        return (new InlineSpanBuilder($conventions ?? self::documentNumbers()))->block($block);
    }

    /**
     * @param list<TextBlock> $blocks
     */
    public static function document(?string $title, array $blocks, ?Conventions $conventions = null): Document
    {
        return (new InlineSpanBuilder($conventions ?? self::documentNumbers()))->document(new Document($title, $blocks));
    }
}
