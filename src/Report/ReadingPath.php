<?php

declare(strict_types=1);

namespace PdfReader\Report;

/**
 * How the document, or a page of it, was read.
 */
enum ReadingPath: string
{
    /** From the layout of pdftohtml: headings, lists, tables, footnotes. */
    case Layout = 'layout';
    /** From the plain text of pdftotext, reflowed into paragraphs: no tables, no footnotes, no headings beyond a guess. */
    case PlainText = 'plain-text';
}
