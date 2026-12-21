<?php

declare(strict_types=1);

namespace PdfReader\Report;

/**
 * What a conversion did not deliver as it would by its layout: the path of the document (layout or plain text, and why
 * the plain text), the pages that got the plain text, and the check of its words against the plain text of pdftotext,
 * or why there is none.
 *
 * A project may show its readers that a document, or some pages of it, were read from the plain text (no tables, no
 * footnotes), and the share of the words that are missing and the pages they are missing on.
 */
final readonly class ReadingReport
{
    /**
     * @param ReadingPath         $path           the path of the document
     * @param FallbackCause|null  $fallbackCause  why the document was read from the plain text; null on the layout path
     * @param int                 $pageCount      the pages of the PDF
     * @param list<int>           $plainTextPages the PDF pages (from 1) whose text came from pdftotext: the scan pages on
     *                                            the layout path, every page on the plain path
     * @param WordCheck|null      $wordCheck      the check of the words; null when they were not checked
     * @param UncheckedCause|null $uncheckedCause why the words were not checked; null when they were
     *
     * @throws \InvalidArgumentException when the report holds both or neither of a word check and a cause, a fallback
     *                                   cause on the layout path or none on the plain path
     */
    public function __construct(
        public ReadingPath $path,
        public ?FallbackCause $fallbackCause,
        public int $pageCount,
        public array $plainTextPages,
        public ?WordCheck $wordCheck,
        public ?UncheckedCause $uncheckedCause,
    ) {
        if (($wordCheck === null) === ($uncheckedCause === null)) {
            throw new \InvalidArgumentException('A reading report holds either a word check or the cause why there is none.');
        }

        if (($path === ReadingPath::PlainText) !== ($fallbackCause !== null)) {
            throw new \InvalidArgumentException('A reading report names a fallback cause exactly when the document was read from the plain text.');
        }
    }

    /** How the PDF page (counted from 1) was read. */
    public function pathOfPage(int $pdfPage): ReadingPath
    {
        if ($this->path === ReadingPath::PlainText || in_array($pdfPage, $this->plainTextPages, true)) {
            return ReadingPath::PlainText;
        }

        return ReadingPath::Layout;
    }
}
