<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The way rotated text runs over the page. Slanted text and text turned upside down have none of the two.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
enum TextDirection
{
    /** Turned counter-clockwise: the text is read from the bottom up. */
    case QuarterTurnLeft;

    /** Turned clockwise: the text is read from the top down. */
    case QuarterTurnRight;

    /**
     * Where a place of the page lies on the way of the text: the value grows in reading direction.
     *
     * @param float $y in pixels from the upper edge of the page
     */
    public function positionAlong(float $y): float
    {
        return $this === self::QuarterTurnLeft ? -$y : $y;
    }
}
