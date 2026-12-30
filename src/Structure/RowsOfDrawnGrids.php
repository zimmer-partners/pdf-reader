<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * Tells whether a line is a row of a drawn grid: it has text in two of its cells, so it is no wrapped line of a sentence.
 * It asks every grid that is drawn, also one that is no table of its own.
 *
 * @internal Helper of ListDetector, not part of the public API.
 */
final readonly class RowsOfDrawnGrids
{
    /**
     * @param array<int, non-empty-list<DrawnGridText>> $gridsByPage by page index
     */
    private function __construct(private array $gridsByPage) {}

    public static function of(StructureDraft $draft): self
    {
        $gridsByPage = [];

        foreach (UprightDrawnGrids::of($draft) as $grid) {
            $gridsByPage[$grid->pageIndex][] = new DrawnGridText($grid);
        }

        return new self($gridsByPage);
    }

    public function holdTheLine(FlowItem $item): bool
    {
        $line = $item->line;

        return $line !== null
            && array_any($this->gridsByPage[$item->pageIndex] ?? [], static fn(DrawnGridText $grid): bool => count($grid->partByCell($line)['cells']) > 1);
    }
}
