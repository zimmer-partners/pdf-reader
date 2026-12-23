<?php

declare(strict_types=1);

namespace PdfReader\Tools;

use PdfReader\Layout\BoxedLine;
use PdfReader\Layout\BoxedWord;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageWordBoxes;
use PdfReader\Layout\RotatedLine;
use PdfReader\Layout\RotatedTextMatcher;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;

/**
 * The numbers that tools/rotated-words.php prints; what each of them counts stands there.
 */
final readonly class RotatedWordCount
{
    public const array NAMES = ['fragments', 'joined', 'words', 'lost', 'styled', 'in', 'before', 'near', 'none', 'agree', 'left', 'right', 'against', 'missed', 'tall', 'upright', 'outside', 'unplaced', 'squeezed'];

    private const int MIN_CHARACTERS_OF_A_TALL_WORD = 3;
    private const float MIN_HEIGHT_OF_A_TALL_WORD_IN_WIDTHS = 1.5;

    /** @var array<string, int> by the names of NAMES */
    public array $numbers;

    /**
     * @param array<string, int> $numbers the names that are missing count 0
     */
    public function __construct(array $numbers = [])
    {
        $this->numbers = array_replace(array_fill_keys(self::NAMES, 0), $numbers);
    }

    public static function ofPage(PageWordBoxes $boxes, PageFragments $page): self
    {
        $matcher = new RotatedTextMatcher();
        $text = $matcher->match($boxes, $page->fragments, $page->width, $page->height);
        $lines = $matcher->findRotatedLines($boxes, $page->fragments);
        $count = new self([
            'fragments' => count($page->fragments),
            'words' => count($text->words),
            'styled' => count(array_filter($text->words, static fn(RotatedWord $word): bool => $word->style !== null)),
            'upright' => count($text->uprightFragmentIndexes),
            'outside' => count($text->outsideFragmentIndexes),
            'unplaced' => count($text->unplacedFragmentIndexes),
            'squeezed' => count($text->squeezedFragmentIndexes),
            'joined' => self::countJoinedFragments($lines),
        ]);

        foreach ($lines as $line) {
            $count = $count->plus(self::ofLine($line));
        }

        $uprightLines = array_diff_key($boxes->lines, array_flip(array_map(static fn(RotatedLine $line): int => $line->index, $lines)));

        foreach ($uprightLines as $line) {
            $count = $count->plus(self::ofUprightLine($line));
        }

        return $count;
    }

    public function plus(self $other): self
    {
        $sums = [];

        foreach ($this->numbers as $name => $number) {
            $sums[$name] = $number + $other->numbers[$name];
        }

        return new self($sums);
    }

    public function toText(): string
    {
        return implode(' ', $this->numbers);
    }

    /**
     * @param list<RotatedLine> $lines
     */
    private static function countJoinedFragments(array $lines): int
    {
        $ids = [];

        foreach ($lines as $line) {
            foreach ($line->fragments as $fragment) {
                if (!$fragment->hasNoWidth()) {
                    $ids[spl_object_id($fragment)] = true;
                }
            }
        }

        return count($ids);
    }

    private static function ofLine(RotatedLine $line): self
    {
        $numbers = [
            'lost' => count($line->words()) - count($line->line->words),
            'left' => $line->direction === TextDirection::QuarterTurnLeft ? 1 : 0,
            'right' => $line->direction === TextDirection::QuarterTurnRight ? 1 : 0,
            'against' => self::hasItsBaseLineOnTheOtherSide($line) ? 1 : 0,
        ];
        $count = new self($numbers);

        foreach ($line->line->words as $word) {
            $count = $count->plus(new self(self::sourceOfTheStyle($line, $word)));
        }

        return $count;
    }

    /**
     * @return array<string, int>
     */
    private static function sourceOfTheStyle(RotatedLine $line, BoxedWord $word): array
    {
        $inside = $line->findFragmentStartingIn($word);
        $before = $line->findLastFragmentBefore($word);
        $source = match (true) {
            $inside !== null => 'in',
            $before !== null => 'before',
            $line->fragments !== [] => 'near',
            default => 'none',
        };
        $fragment = $inside ?? $before;

        return [$source => 1, 'agree' => $fragment !== null && self::shareTheirText($fragment, $word) ? 1 : 0];
    }

    private static function shareTheirText(TextFragment $fragment, BoxedWord $word): bool
    {
        // A fragment can begin with the end of one word and go on into the next, so its words are compared one by one.
        $partsOfTheFragment = explode(' ', $fragment->text);

        return array_any($partsOfTheFragment, static fn(string $part): bool => str_contains($part, $word->text) || str_contains($word->text, $part));
    }

    private static function hasItsBaseLineOnTheOtherSide(RotatedLine $line): bool
    {
        $fragment = $line->fragments[0] ?? null;

        // A fragment with a width starts at the base line of the first of its lines only.
        if ($fragment === null || !$fragment->hasNoWidth()) {
            return false;
        }

        $isNearTheRightEdge = $line->line->right - $fragment->left < $fragment->left - $line->line->left;

        return $isNearTheRightEdge !== ($line->direction === TextDirection::QuarterTurnLeft);
    }

    private static function ofUprightLine(BoxedLine $line): self
    {
        $first = $line->words[0];
        $last = $line->words[count($line->words) - 1];

        if ($first !== $last) {
            $isRotated = abs($last->top + $last->bottom - $first->top - $first->bottom) > abs($last->left + $last->right - $first->left - $first->right);

            return new self(['missed' => $isRotated ? count($line->words) : 0]);
        }

        $isTall = mb_strlen($first->text) >= self::MIN_CHARACTERS_OF_A_TALL_WORD
            && $first->bottom - $first->top >= self::MIN_HEIGHT_OF_A_TALL_WORD_IN_WIDTHS * ($first->right - $first->left);

        return new self(['tall' => $isTall ? 1 : 0]);
    }
}
