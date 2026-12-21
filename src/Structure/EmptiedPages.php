<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The scan pages whose content was taken out of the layout (PdfLayout::withoutTheContentOfPages): their text comes from
 * the plain text and is put in after the structuring, so nothing of the layout goes on over them (a paragraph, a list
 * item, a quote, a table of contents, a table of two columns in the margin), as nothing would go on over the scan text.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class EmptiedPages
{
    /**
     * @param list<int> $pageIndexes from 0
     */
    public function __construct(private array $pageIndexes = []) {}

    /**
     * Whether an emptied page lies strictly between the pages of the two items.
     */
    public function standsBetween(FlowItem $above, FlowItem $below): bool
    {
        return $this->standsBetweenPages($above->pageIndex, $below->pageIndex);
    }

    /**
     * Whether an emptied page lies strictly between the two pages (indexes from 0).
     */
    public function standsBetweenPages(int $abovePageIndex, int $belowPageIndex): bool
    {
        return array_any($this->pageIndexes, static fn(int $pageIndex): bool => $pageIndex > $abovePageIndex && $pageIndex < $belowPageIndex);
    }
}
