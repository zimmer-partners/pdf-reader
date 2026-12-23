<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The word boxes of the pages that the layout reader asked for: every asked page has either its boxes or a shortfall.
 *
 * @internal Handed to the layout reader, not part of the public API.
 */
final readonly class WordBoxScan
{
    /**
     * @param array<int, PageWordBoxes>    $boxesByPageIndex
     * @param array<int, WordBoxShortfall> $shortfallsByPageIndex
     */
    public function __construct(
        public array $boxesByPageIndex,
        public array $shortfallsByPageIndex,
    ) {}
}
