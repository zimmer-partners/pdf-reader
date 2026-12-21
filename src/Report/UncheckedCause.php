<?php

declare(strict_types=1);

namespace PdfReader\Report;

/**
 * Why the words of a conversion were not checked against the plain text of pdftotext.
 */
enum UncheckedCause: string
{
    /** The PHP extension intl is not loaded: the words cannot be split and compared as the check needs. */
    case IntlMissing = 'intl-missing';
    /** pdftotext could not read the plain text (reported to the problem reporter). */
    case PlainTextNotRead = 'plain-text-not-read';
    /** The time budget of the conversion was used up before the check. */
    case NoTimeLeft = 'no-time-left';
    /**
     * Less memory is left under `memory_limit` than the check would need (estimated from the size of the plain text): it
     * is skipped, so that it never costs the conversion.
     */
    case NotEnoughMemory = 'not-enough-memory';
    /** The check itself failed (reported to the problem reporter); the document is not affected. */
    case CheckFailed = 'check-failed';
}
