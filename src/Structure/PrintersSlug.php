<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The form of a printer's slug: the line a layout program prints beside the trim area of a page, the name of the layout
 * file, its page number and the date and time of the output ("tabelle_bb_27.indd 2 19.08.2026 14:19:34"). A page
 * placed into another page keeps the slug of its own file, so it can stand on the page of the document.
 *
 * The form alone is no proof (a text may name a file and a time); the caller also needs the place: outside the text
 * frame (a slug runs across the trim width of the placed page, so it reaches beyond the sides of the text).
 *
 * @internal Helper of PageNumberRemover, not part of the public API.
 */
final class PrintersSlug
{
    /** Files of layout programs (InDesign, QuarkXPress, Illustrator) and of the PDF they write. */
    private const FILE = '\S(?:.*\S)?\.(?:indd|indt|idml|qxp|qxd|ai|pdf)';

    /** A page number, maybe with one word before it ("Page 3", "Seite 3"). */
    private const PAGE = '(?:\p{L}+\s+)?\d{1,4}';

    /** A day as 19.08.2026, 08/19/2026 or 2026-08-19. */
    private const DATE = '(?:\d{1,2}[.\/]\d{1,2}[.\/]\d{2,4}|\d{4}-\d{2}-\d{2})';

    /** A time with or without seconds, in 24 or 12 hours. */
    private const TIME = '\d{1,2}:\d{2}(?::\d{2})?(?:\s*[AP]M)?';

    public static function isTheFormOf(string $text): bool
    {
        $pattern = '/^' . self::FILE . '(?:\s+' . self::PAGE . ')?\s+' . self::DATE . '\s+' . self::TIME . '(?:\s+' . self::PAGE . ')?$/iu';

        return preg_match($pattern, trim($text)) === 1;
    }
}
