<?php

declare(strict_types=1);

namespace PdfReader\Report;

/**
 * The words of the plain text of one PDF page that the document does not hold.
 *
 * A project may show its readers that a page lost words and how many; the words lost without a reason may point to a
 * fault of the library worth reporting, the examples show which.
 */
final readonly class PageLoss
{
    /**
     * @param int                $pdfPage           the PDF page, counted from 1
     * @param int                $lostWithoutReason words of the page missing from the document with no entry in the list
     *                                              of removed text
     * @param array<string, int> $lostWithReason    reason => words lost on the page with that reason (the reasons are
     *                                              those of WordCheck::$lostWithReason)
     * @param list<string>       $examples          up to five of the words lost without a reason, the most frequent first
     */
    public function __construct(public int $pdfPage, public int $lostWithoutReason, public array $lostWithReason, public array $examples) {}

    /** The words of the page missing from the document, with or without a reason. */
    public function lost(): int
    {
        return $this->lostWithoutReason + array_sum($this->lostWithReason);
    }
}
