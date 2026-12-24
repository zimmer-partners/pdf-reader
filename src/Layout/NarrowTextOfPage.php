<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Completeness\RemovalReason;

/**
 * What becomes of the fragments of a page that are far too narrow for their letters (TextFragment::isFarTooNarrow()).
 * The word boxes of pdftotext tell rotated text, which the page then knows word by word, from upright text. Without them
 * every such fragment counts as rotated.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class NarrowTextOfPage
{
    /**
     * An upright character without a width is read when it is a letter, a digit or a combining mark. Any other sign shows
     * nothing without an extent: 26.5293.01, page 1, holds an "_" inside a word that the page does not show.
     */
    private const string READABLE_WITHOUT_A_WIDTH = '/[\p{L}\p{N}\p{M}]/u';

    /**
     * @param array<int, RemovalReason> $reasonsForLeavingOut by the index of the fragment on the page
     * @param array<int, list<int>>     $lineIndexesOfPieces  the rotated lines that a fragment is a piece of, by the index of the fragment on the page
     * @param list<RotatedWord>         $rotatedWords         line by line in reading order; empty without word boxes
     */
    private function __construct(
        private array $reasonsForLeavingOut,
        private array $lineIndexesOfPieces = [],
        public array $rotatedWords = [],
    ) {}

    /**
     * @param PageFragments      $page  with all its fragments, also those that are left out for other reasons
     * @param PageWordBoxes|null $boxes null when the page has no word boxes
     */
    public static function of(PageFragments $page, ?PageWordBoxes $boxes): self
    {
        $narrowFragments = array_filter($page->fragments, static fn(TextFragment $fragment): bool => $fragment->isFarTooNarrow());

        if ($boxes === null) {
            return new self(array_map(static fn(): RemovalReason => RemovalReason::Rotated, $narrowFragments));
        }

        $indexesOnThePage = array_keys($narrowFragments);
        $narrowFragments = array_values($narrowFragments);
        $rotatedText = new RotatedTextMatcher()->match($boxes, $narrowFragments, $page->width, $page->height);
        $reasonsOnThePage = [];
        $lineIndexesOfPieces = [];

        foreach (self::findReasons($rotatedText, $narrowFragments) as $index => $reason) {
            $reasonsOnThePage[$indexesOnThePage[$index]] = $reason;
        }

        foreach ($rotatedText->lineIndexesOfFragments as $index => $lineIndexes) {
            $lineIndexesOfPieces[$indexesOnThePage[$index]] = $lineIndexes;
        }

        return new self($reasonsOnThePage, $lineIndexesOfPieces, $rotatedText->words);
    }

    /**
     * A page turned upright holds the rotated words of its sheet as fragments, so none of its fragments is judged as narrow.
     *
     * @param list<RotatedWord> $wordsLeftOut the rotated words that became no fragment, in no fixed order
     */
    public static function ofATurnedPage(array $wordsLeftOut): self
    {
        return new self([], [], $wordsLeftOut);
    }

    /**
     * The same page with the furniture of its margin left out: the fragments get their reason and are no pieces of rotated
     * lines any more. A line made of furniture alone leaves the rotated words, one with another piece stays whole.
     *
     * @param array<int, RemovalReason> $reasonsByFragmentIndex why a fragment is furniture, by its index on the page
     */
    public function withMarginFurniture(array $reasonsByFragmentIndex): self
    {
        $lineIndexesOfOtherPieces = array_diff_key($this->lineIndexesOfPieces, $reasonsByFragmentIndex);
        $linesWithFurniture = array_merge(...array_intersect_key($this->lineIndexesOfPieces, $reasonsByFragmentIndex));
        $linesOfFurniture = array_diff($linesWithFurniture, array_merge(...$lineIndexesOfOtherPieces));

        return new self(
            array_replace($this->reasonsForLeavingOut, $reasonsByFragmentIndex),
            $lineIndexesOfOtherPieces,
            array_values(array_filter($this->rotatedWords, static fn(RotatedWord $word): bool => !in_array($word->lineIndex, $linesOfFurniture, true))),
        );
    }

    /**
     * @param list<TextFragment> $narrowFragments
     *
     * @return array<int, RemovalReason> by the index among the narrow fragments
     */
    private static function findReasons(RotatedTextOfPage $rotatedText, array $narrowFragments): array
    {
        $signsWithoutAnExtent = array_filter(
            $rotatedText->uprightFragmentIndexes,
            static fn(int $index): bool => preg_match(self::READABLE_WITHOUT_A_WIDTH, $narrowFragments[$index]->text) !== 1,
        );

        return array_fill_keys($rotatedText->outsideFragmentIndexes, RemovalReason::OutsideThePage)
            + array_fill_keys($rotatedText->unplacedFragmentIndexes, RemovalReason::Rotated)
            + array_fill_keys($rotatedText->squeezedFragmentIndexes, RemovalReason::SqueezedText)
            + array_fill_keys($signsWithoutAnExtent, RemovalReason::UnreadablySmall);
    }

    /**
     * Whether the fragment is a piece of a rotated line, whose words the page knows.
     */
    public function isInARotatedLine(int $fragmentIndex): bool
    {
        return isset($this->lineIndexesOfPieces[$fragmentIndex]);
    }

    /**
     * Null for a fragment that is wide enough, for an upright character read without a width and for a piece of a rotated line.
     */
    public function findReasonForLeavingOut(int $fragmentIndex): ?RemovalReason
    {
        return $this->reasonsForLeavingOut[$fragmentIndex] ?? null;
    }

    /**
     * @return list<string> the words of each rotated line, joined by a space
     */
    public function textsOfRotatedLines(): array
    {
        $wordsByLine = [];

        foreach ($this->rotatedWords as $word) {
            $wordsByLine[$word->lineIndex][] = $word->text;
        }

        return array_map(static fn(array $words): string => implode(' ', $words), array_values($wordsByLine));
    }
}
