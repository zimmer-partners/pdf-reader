<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * A plugin for project links in the text, for example a business number that links to its page. The renderer puts the
 * pattern as the last alternative into its one combined pattern, so that a web address is taken whole before a
 * reference inside it could match.
 */
interface ReferenceLinker
{
    /**
     * PCRE source without delimiters; the flags `i` and `u` apply; no group named marker, web, doiReference, doi, email or reference.
     */
    public function providePatternOfReferences(): string;

    /**
     * The link target for a text the pattern matched.
     */
    public function buildLinkTargetForReference(string $reference): string;
}
