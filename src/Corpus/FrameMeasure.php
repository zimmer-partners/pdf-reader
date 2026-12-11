<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Scores a reference page against its entry in `<id>.frames.json` (see FramesJsonFormatter): both edges of the frame must
 * lie within the tolerance of the reference, a page without a frame must be measured without one, and the three flags
 * (header, footer, footnotes) must be equal.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FrameMeasure
{
    /** Two edges count as equal within this many per mille of the page height: about one and a half body lines. */
    public const int TOLERANCE_IN_PER_MILLE = 15;

    private const string PAGE_MISSING = 'page missing';
    private const string NO_FRAME = '-';

    /**
     * @param array{frame: array{top: int, bottom: int}|null, header: bool, footer: bool, footnotes: bool}|null $page the entry of the page, null when the file has none
     */
    public function score(FrameReference $reference, ?array $page): FrameScore
    {
        if ($page === null) {
            return new FrameScore($reference, self::PAGE_MISSING, false, false, false, false, false);
        }

        $isFrameRight = $this->isFrameRight($reference, $page['frame']);
        $isHeaderRight = $reference->hasHeader === $page['header'];
        $isFooterRight = $reference->hasFooter === $page['footer'];
        $isFootnotesRight = $reference->hasFootnotes === $page['footnotes'];

        return new FrameScore(
            $reference,
            $this->describePage($page),
            $isFrameRight && $isHeaderRight && $isFooterRight && $isFootnotesRight,
            $isFrameRight,
            $isHeaderRight,
            $isFooterRight,
            $isFootnotesRight,
        );
    }

    /**
     * @param array{top: int, bottom: int}|null $frame
     */
    private function isFrameRight(FrameReference $reference, ?array $frame): bool
    {
        if ($reference->top === null || $reference->bottom === null || $frame === null) {
            return $reference->top === null && $frame === null;
        }

        return abs($frame['top'] - $reference->top) <= self::TOLERANCE_IN_PER_MILLE
            && abs($frame['bottom'] - $reference->bottom) <= self::TOLERANCE_IN_PER_MILLE;
    }

    /**
     * @param array{frame: array{top: int, bottom: int}|null, header: bool, footer: bool, footnotes: bool} $page
     */
    private function describePage(array $page): string
    {
        $frame = $page['frame'] === null ? self::NO_FRAME : $page['frame']['top'] . '-' . $page['frame']['bottom'];

        return sprintf('%s %s %s %s', $frame, $this->yesOrNo($page['header']), $this->yesOrNo($page['footer']), $this->yesOrNo($page['footnotes']));
    }

    private function yesOrNo(bool $isSet): string
    {
        return $isSet ? 'y' : 'n';
    }
}
