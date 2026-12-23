<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The rotated text of a sheet as it stands on the page that is turned upright.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class TurnedText
{
    /**
     * @param list<TextFragment> $fragments    from top to bottom, then from left to right, in pixels of the turned page
     * @param list<RotatedWord>  $wordsLeftOut the words that became no fragment, in pixels of the sheet
     */
    public function __construct(
        public array $fragments,
        public array $wordsLeftOut,
    ) {}
}
