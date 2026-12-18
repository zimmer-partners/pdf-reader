<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;

/**
 * The rendered level of the headings of one document, so that the outline skips no level: a heading is at most one
 * level deeper than the heading before it. One outline serves one document.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class HeadingOutline
{
    private int $latestLevel = 0;

    /**
     * @param int $lowestLevel the level of the first heading of a document at the most (1 = the top level of the format)
     */
    public function __construct(private readonly int $lowestLevel) {}

    public function levelOf(TextBlock $heading): int
    {
        $this->latestLevel = max($this->lowestLevel, min($heading->level, $this->latestLevel + 1));

        return $this->latestLevel;
    }
}
