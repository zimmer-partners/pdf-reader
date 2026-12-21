<?php

declare(strict_types=1);

namespace PdfReader\Report;

/**
 * Why a whole document was read from the plain text instead of its layout.
 */
enum FallbackCause: string
{
    /** pdftohtml could not read the layout (it failed or ran out of time). */
    case LayoutNotRead = 'layout-not-read';
    /** The stages of the profile failed on the layout. */
    case StructuringFailed = 'structuring-failed';
    /**
     * The layout holds too little text to trust: a scan whose text layer pdftohtml does not see, read as a whole, or a
     * layout that has too little text left once its scan pages are taken out.
     */
    case TooLittleTextInTheLayout = 'too-little-text-in-the-layout';
}
