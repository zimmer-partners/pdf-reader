<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The scan pages whose content was taken out of the layout (PdfLayout::withoutTheContentOfPages): their text comes from
 * the plain text and is put in after the structuring, so no paragraph, list item or quote of the layout goes on over
 * them, as none would go on over the scan text.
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
        return array_any($this->pageIndexes, static fn(int $pageIndex): bool => $pageIndex > $above->pageIndex && $pageIndex < $below->pageIndex);
    }
}
