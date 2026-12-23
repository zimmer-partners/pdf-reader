<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A sheet set sideways as the upright page it shows. The turned text still has to be read like the text of any page. The
 * upright texts of the sheet were read there already: they belong to the page whatever their place on it is, also beyond
 * its edge, so they are not judged again.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class TurnedPage
{
    /**
     * @param DrawnPage          $page             the turned text alone, in the size of the turned page
     * @param list<RotatedWord>  $wordsLeftOut     the rotated words that the page does not hold, in pixels of the sheet
     * @param list<TextFragment> $uprightFragments the readable upright texts of the sheet, with their place on the turned page
     */
    public function __construct(
        public DrawnPage $page,
        public PageTurn $turn,
        public array $wordsLeftOut,
        public array $uprightFragments,
    ) {}
}
