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
     * PCRE source without delimiters; the flags `i` and `u` apply.
     *
     * - One self-contained expression with balanced groups; no `)|(` that breaks out of the alternative, no unescaped `~`.
     * - It must not match the empty string.
     * - No group named marker, web, doiReference, doi, email or reference.
     * - No numbered back references (named or relative ones only), because the number would shift inside the combined pattern.
     * - It is the LAST alternative of the combined pattern, so web addresses, DOIs and e-mail addresses win where they overlap.
     *
     * A pattern that does not compile is refused when the renderer is built.
     */
    public function providePatternOfReferences(): string;

    /**
     * The link target for a text the pattern matched.
     */
    public function buildLinkTargetForReference(string $reference): string;
}
