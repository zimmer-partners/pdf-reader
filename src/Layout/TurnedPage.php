<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A sheet set sideways as the upright page it shows.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class TurnedPage
{
    /**
     * @param DrawnPage         $page         the turned text and the upright text of the sheet, in the size of the turned page
     * @param list<RotatedWord> $wordsLeftOut the rotated words that the page does not hold, in pixels of the sheet
     */
    public function __construct(
        public DrawnPage $page,
        public PageTurn $turn,
        public array $wordsLeftOut,
    ) {}
}
