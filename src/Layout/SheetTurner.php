<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Turns a sheet whose text is set sideways into the upright page that it shows. SidewaysPageTurner is the only turner;
 * the interface lets a test make the turn fail inside the layout reader.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
interface SheetTurner
{
    /**
     * @param DrawnPage          $sheet                    as pdftohtml delivers it
     * @param list<TextFragment> $readableUprightFragments the upright fragments that the sheet would read, with their place
     *                                                     on the sheet; none of them a piece of the rotated text
     * @param list<RotatedWord>  $rotatedWords             all rotated words of the sheet, line by line in reading order
     *
     * @return TurnedPage|null null for a sheet that is not set sideways
     */
    public function turn(DrawnPage $sheet, array $readableUprightFragments, array $rotatedWords): ?TurnedPage;
}
