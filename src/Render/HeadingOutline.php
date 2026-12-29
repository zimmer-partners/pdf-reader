<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;

/**
 * The rendered level of the headings of one document, so that the outline skips no level and siblings have one depth: a
 * heading stands one level below its ancestor, the nearest heading before it with a smaller level; one without an ancestor
 * stands at the top. After a jump (levels 1, 4, 4) the headings of level 4 are all one below the first. One outline serves
 * one document.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class HeadingOutline
{
    /** @var list<int> the levels of the latest heading and of its ancestors, ascending */
    private array $openLevels = [];

    /**
     * @param int $lowestLevel the level no heading goes below, the first one included (1 = the top level of the format)
     */
    public function __construct(private readonly int $lowestLevel) {}

    public function levelOf(TextBlock $heading): int
    {
        $ancestors = array_values(array_filter($this->openLevels, static fn(int $level): bool => $level < $heading->level));
        $this->openLevels = [...$ancestors, $heading->level];

        return max($this->lowestLevel, count($this->openLevels));
    }
}
