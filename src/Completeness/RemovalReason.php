<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * Why the reading left a text out. A reason is either a rightful removal (the text does not belong to the reading text:
 * page furniture, a second copy, text nobody sees) or a loss with a known reason (a reader misses the text; it is
 * dropped on purpose today because the library cannot read it well).
 *
 * @internal Part of the list of removed text, not part of the public API.
 */
enum RemovalReason: string
{
    /** A text drawn a second time on the same spot (a shadow, a heavier look): the second copy. */
    case DrawnTwice = 'drawn-twice';
    /** A text whose characters were written twice ("ZZwwiisscchheenn"), as it was drawn; the reading writes it once. */
    case WrittenTwice = 'written-twice';
    /** A text that lies outside the page. */
    case OutsideThePage = 'outside-the-page';
    /** A chapter tab at the right edge of the page that the edge cuts off. */
    case TabCutByThePageEdge = 'tab-cut-by-the-page-edge';
    /** Rotated text (without a width, or with one far too small for its letters). */
    case Rotated = 'rotated';
    /** Upright text squeezed into a width far too small for it: the name of a glyph, drawn as an icon. */
    case SqueezedText = 'squeezed-text';
    /** Text too small to read (the limit is the layout reader's), or an upright sign without any extent, which shows nothing. */
    case UnreadablySmall = 'unreadably-small';
    /** A page number. */
    case PageNumber = 'page-number';
    /** A running header or footer, with or without its page number. */
    case RunningHeaderOrFooter = 'running-header-or-footer';
    /** The page number behind an entry of a printed table of contents. */
    case ContentsPageNumber = 'contents-page-number';
    /** A label inside a detected graphic. */
    case TextOfAGraphic = 'text-of-a-graphic';
    /**
     * The number of the document under its title ("23.5123.01"): on the first page of the plain text path, or in the
     * first paragraph that TitleExtractor takes as the title. Removed rightly: the number identifies the document, it is
     * metadata of the title, not reading text, and a project that needs it has it from its own source.
     */
    case DocumentNumberUnderTheTitle = 'document-number-under-the-title';
    /**
     * The printed number of a footnote marker in a heading, a contents entry or the title: they show no markers, so the
     * reader does not see that the note belongs there (the note itself stays).
     */
    case FootnoteMarkerOfAHeading = 'footnote-marker-of-a-heading';
    /** A bullet written as a letter (the small "o" of Word): the list item shows its bullet instead. */
    case BulletWrittenAsALetter = 'bullet-written-as-a-letter';
    /**
     * The slug a layout program prints beside the trim area of a page (file name, page, date and time of the output),
     * left on the page by a page placed into it: a mark of the printer, no reading text.
     */
    case PrintersSlug = 'printers-slug';
    /** Rotated text that repeats in the margin: the tab of a department or a chapter, the line of the printer. */
    case MarginFurniture = 'margin-furniture';
    /** Large, pale text under the text of the page. */
    case Watermark = 'watermark';

    /** Whether a reader misses the text (a loss with a reason) rather than the text not belonging to the reading. */
    public function isLoss(): bool
    {
        return match ($this) {
            self::Rotated, self::UnreadablySmall, self::TextOfAGraphic, self::FootnoteMarkerOfAHeading => true,
            default => false,
        };
    }
}
