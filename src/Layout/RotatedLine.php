<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A line of pdftotext that runs up or down the page, with the fragments of pdftohtml that start in it. The line knows
 * the words and their boxes, the fragments know the style; they are cut at different places, so a word can hold several
 * fragments and a fragment several words.
 *
 * pdftohtml gives a fragment of rotated text no direction and no extent: its left edge is the base line, and the text
 * starts a fixed share of the height below its upper edge, whichever way it runs. Lines close beside each other it can
 * join to one fragment, which then reaches from the base line of the first to that of the last.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class RotatedLine
{
    /**
     * Where the text of a fragment starts, as a share of its height from its upper edge. In the public corpora letters of
     * 14 pixels and more start at most 0.1 heights away from it (arxiv-attention, page 13).
     */
    private const float START_SHARE_OF_THE_HEIGHT = 0.8;

    /** How far the start of a fragment lies from the edge of its word at most, as a share of the height of the fragment. */
    private const float MAX_DISTANCE_ALONG_IN_HEIGHTS = 0.15;

    /**
     * pdftohtml cuts the place and the height to whole pixels, which moves the start of small text by up to 1.9 pixels
     * (bs-budget-2027, pages 31 and 32).
     */
    private const float MIN_TOLERANCE_ALONG_IN_PIXELS = 2.0;

    /**
     * The length of the space that a fragment can start with, as a share of its height: 0.25 to 0.35 in the public
     * corpora (26.0939.01, pages 17 and 18, and de-kindergeld-form, page 1).
     */
    private const float SPACE_LENGTH_IN_HEIGHTS = 0.3;

    /** The length of a letter that has no box of its own, as a share of the height of its fragment. */
    private const float LETTER_LENGTH_IN_HEIGHTS = 0.5;

    /** @var list<TextFragment> in reading order */
    public array $fragments;

    /** @var list<BoxedWord|null> the word that each fragment starts with or goes on with, null when pdftotext has none */
    private array $wordsOfFragments;

    /**
     * @param int                $index     the index of the line among the lines of the page
     * @param list<TextFragment> $fragments the far too narrow fragments that start in the line or cross it, in any order
     */
    public function __construct(
        public int $index,
        public BoxedLine $line,
        public TextDirection $direction,
        array $fragments,
    ) {
        usort($fragments, fn(TextFragment $a, TextFragment $b): int => $this->positionOf($a) <=> $this->positionOf($b));
        $this->fragments = $fragments;
        $this->wordsOfFragments = array_map($this->findWordAtTheStartOf(...), $fragments);
    }

    /**
     * The height of the page at which the text of a rotated fragment starts.
     */
    public static function startOf(TextFragment $fragment): float
    {
        return $fragment->top + self::START_SHARE_OF_THE_HEIGHT * $fragment->height;
    }

    /**
     * How far the start of a fragment may lie from the edge of the word it belongs to, along the text.
     */
    public static function toleranceAlongOf(TextFragment $fragment): float
    {
        return max(self::MIN_TOLERANCE_ALONG_IN_PIXELS, self::MAX_DISTANCE_ALONG_IN_HEIGHTS * $fragment->height);
    }

    /**
     * How far a fragment may start before the box it belongs to: the box begins with a letter, the fragment perhaps with
     * the space before it.
     */
    public static function toleranceBeforeTheBoxOf(TextFragment $fragment): float
    {
        return self::toleranceAlongOf($fragment) + ($fragment->spaceBefore ? self::SPACE_LENGTH_IN_HEIGHTS * $fragment->height : 0.0);
    }

    /**
     * @return list<RotatedWord> in reading order, together with the text that only pdftohtml knows
     */
    public function words(): array
    {
        $words = array_map(fn(BoxedWord $word): RotatedWord => new RotatedWord(
            $word->text,
            $word->left,
            $word->top,
            $word->right,
            $word->bottom,
            $this->direction,
            $this->index,
            $this->findStyleOf($word),
        ), $this->line->words);

        foreach ($this->fragments as $index => $fragment) {
            // A fragment with a width holds the text of several lines, so its text has no place in one of them.
            if ($this->wordsOfFragments[$index] === null && $fragment->hasNoWidth()) {
                $words[] = $this->wordOfALostText($fragment);
            }
        }

        usort($words, fn(RotatedWord $a, RotatedWord $b): int => $this->direction->startOf($a) <=> $this->direction->startOf($b));

        return $words;
    }

    /**
     * The first fragment that starts inside the word.
     */
    public function findFragmentStartingIn(BoxedWord $word): ?TextFragment
    {
        return array_find($this->fragments, fn(TextFragment $fragment, int $index): bool => $this->wordsOfFragments[$index] === $word);
    }

    /**
     * The last fragment that starts before the word: its text can run on into the word.
     */
    public function findLastFragmentBefore(BoxedWord $word): ?TextFragment
    {
        return array_find(array_reverse($this->fragments), fn(TextFragment $fragment): bool => $this->positionOf($fragment) < $this->direction->startOf($word));
    }

    private function findStyleOf(BoxedWord $word): ?RotatedWordStyle
    {
        if ($this->fragments === []) {
            return null;
        }

        $fragmentInTheWord = $this->findFragmentStartingIn($word);
        $fragmentRunningIntoTheWord = $this->findLastFragmentBefore($word);
        $nearestFragmentBehindTheWord = $this->fragments[0];

        return self::styleOf($fragmentInTheWord ?? $fragmentRunningIntoTheWord ?? $nearestFragmentBehindTheWord);
    }

    /**
     * The word that the fragment starts with or goes on with. A fragment that starts with a space belongs to the word
     * behind the space.
     *
     * @return BoxedWord|null null when pdftotext has no word for the text of the fragment
     */
    private function findWordAtTheStartOf(TextFragment $fragment): ?BoxedWord
    {
        $start = $this->positionOf($fragment);
        $tolerance = self::toleranceAlongOf($fragment);
        $nextWord = array_find($this->line->words, fn(BoxedWord $word): bool => $this->direction->startOf($word) >= $start - $tolerance);
        $startsWithTheNextWord = $nextWord !== null && $this->direction->startOf($nextWord) <= $start + self::toleranceBeforeTheBoxOf($fragment);

        if ($startsWithTheNextWord) {
            return $nextWord;
        }

        return array_find($this->line->words, fn(BoxedWord $word): bool => $this->direction->startOf($word) <= $start && $this->goesOnWith($fragment, $word));
    }

    /**
     * Whether a fragment that starts behind the start of the word holds a part of it. At the end of the word the place
     * alone does not tell: there the fragment is the last character of the word ("BFS," cut before the comma) or a text
     * that pdftotext lost.
     */
    private function goesOnWith(TextFragment $fragment, BoxedWord $word): bool
    {
        $distanceToTheEnd = $this->direction->endOf($word) - $this->positionOf($fragment);
        $tolerance = self::toleranceAlongOf($fragment);

        return $distanceToTheEnd > $tolerance
            || ($distanceToTheEnd >= -$tolerance && mb_substr($word->text, -1) === mb_substr($fragment->text, 0, 1));
    }

    /**
     * pdftotext leaves out some ligatures, so the text has no box; its place and its height are those of the fragment.
     */
    private function wordOfALostText(TextFragment $fragment): RotatedWord
    {
        $start = self::startOf($fragment);
        $length = self::LETTER_LENGTH_IN_HEIGHTS * $fragment->height * mb_strlen($fragment->text);
        $runsUp = $this->direction === TextDirection::QuarterTurnLeft;

        return new RotatedWord(
            $fragment->text,
            $this->line->left,
            $runsUp ? $start - $length : $start,
            $this->line->right,
            $runsUp ? $start : $start + $length,
            $this->direction,
            $this->index,
            self::styleOf($fragment),
        );
    }

    private static function styleOf(TextFragment $fragment): RotatedWordStyle
    {
        return new RotatedWordStyle($fragment->fontSize, $fragment->bold, $fragment->italic);
    }

    private function positionOf(TextFragment $fragment): float
    {
        return $this->direction->positionAlong(self::startOf($fragment));
    }
}
