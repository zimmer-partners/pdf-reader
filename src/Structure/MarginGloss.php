<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * A gloss that MarginGlossExtractor found: its text and what the lines it stood in are without it.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class MarginGloss
{
    /**
     * @param array<int, ?LayoutLine> $linesWithoutGloss the position of each line of the gloss in the flow => the line
     *                                                   without the gloss, or null where nothing is left
     * @param int                     $firstPosition     the position of the first line of the gloss
     */
    public function __construct(
        public array $linesWithoutGloss,
        public int $firstPosition,
        public string $text,
    ) {}
}
