<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Render\ReferenceLinker;

/**
 * A linker whose pattern is given by the test, for patterns that do not compile.
 */
final class InvalidPatternReferenceLinker implements ReferenceLinker
{
    public function __construct(private readonly string $pattern) {}

    public function providePatternOfReferences(): string
    {
        return $this->pattern;
    }

    public function buildLinkTargetForReference(string $reference): string
    {
        return '/' . $reference;
    }
}
