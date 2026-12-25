<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;

/**
 * Where the items of each page stand in the flow, looked up once for the whole document. The footnotes at the end of the flow
 * are no items of their page.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class PositionsByPage
{
    /**
     * @param array<int, non-empty-list<int>> $positionsByPage by page index; a page without items is missing
     * @param list<int>                       $endsOfPages     by page index, up to the last page with an item
     */
    private function __construct(private array $positionsByPage, private array $endsOfPages) {}

    /**
     * @param list<FlowItem> $items
     */
    public static function of(array $items): self
    {
        $positionsByPage = [];

        foreach ($items as $position => $item) {
            if ($item->block?->kind !== BlockKind::Footnote) {
                $positionsByPage[$item->pageIndex][] = $position;
            }
        }

        $lastPageIndex = $positionsByPage === [] ? -1 : max(array_keys($positionsByPage));
        $endsOfPages = [];
        $end = 0;

        for ($pageIndex = 0; $pageIndex <= $lastPageIndex; ++$pageIndex) {
            $positions = $positionsByPage[$pageIndex] ?? [];
            $end = $positions === [] ? $end : max($end, $positions[count($positions) - 1] + 1);
            $endsOfPages[] = $end;
        }

        return new self($positionsByPage, $endsOfPages);
    }

    /**
     * @return list<int> in the order of the flow
     */
    public function onPage(int $pageIndex): array
    {
        return $this->positionsByPage[$pageIndex] ?? [];
    }

    /**
     * @return int the position after the last item of the page and of the pages before it; 0 when there is none
     */
    public function endOfPage(int $pageIndex): int
    {
        return $this->endsOfPages[min($pageIndex, count($this->endsOfPages) - 1)] ?? 0;
    }
}
