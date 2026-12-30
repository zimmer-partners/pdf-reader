<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\DrawnGridFinder;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\RunPiece;
use PdfReader\Layout\SvgDrawingReader;

/**
 * Cuts a run at the sides of the cells it lies over: pdftohtml writes the texts of two cells as one piece when they stand
 * close to each other, and the layout reader writes touching pieces together (the raised number of a clause and the line
 * that ends in the cell before it). Where the words stand is estimated from the widths of their letters and the blanks
 * drawn between them (RunPiece::findWords()), so a side may lie a little beside the gap that it stands for: up to 4.4 pixels
 * in the corpora. One that lies further from every gap than the gap is wide says that the estimate is off or that the text
 * goes on over the side (hasAnUnclearSide()); then nothing tells which words belong to which cell.
 *
 * @internal Helper of DrawnGridText, not part of the public API.
 */
final readonly class RunAcrossCells
{
    /** A text that reaches over a side no further than this may still belong to the cell behind it. */
    public const float MIN_TOLERANCE_IN_PIXELS = DrawnGridFinder::MEETING_DISTANCE_POINTS * SvgDrawingReader::PIXELS_PER_POINT;

    /**
     * @param non-empty-list<array{start: int, piece: RunPiece, length: int, left: float, right: float}> $words of the run; start and length in characters
     */
    private function __construct(private LayoutRun $run, private array $words) {}

    public static function of(LayoutRun $run): self
    {
        $words = [];
        $start = 0;

        foreach ($run->pieces === [] ? [new RunPiece($run->text, $run->left, $run->right)] : $run->pieces as $piece) {
            foreach ($piece->findWords() as $word) {
                $words[] = ['start' => $start + $word['start'], 'piece' => $piece] + $word;
            }

            $start += mb_strlen($piece->text);
        }

        return new self($run, $words);
    }

    /**
     * @param list<float> $sides from left to right
     *
     * @return non-empty-list<LayoutRun>
     */
    public function cutAt(array $sides): array
    {
        $isInTheRun = fn(int $word): bool => $word > 0 && $word < count($this->words);
        $firstWords = array_values(array_unique(array_filter(array_map($this->findWordBehindTheGapAt(...), $sides), $isInTheRun)));

        if ($firstWords === []) {
            return [$this->run];
        }

        $runs = [];

        foreach ([0, ...$firstWords] as $index => $first) {
            $runs[] = $this->buildRun($first, ($firstWords[$index] ?? count($this->words)) - 1);
        }

        return $runs;
    }

    /**
     * Whether a side lies inside a word and not right beside a gap. A single word is never cut: it is the text of one cell
     * wherever it reaches.
     *
     * @param list<float> $sides
     */
    public function hasAnUnclearSide(array $sides): bool
    {
        return count($this->words) > 1 && array_any($sides, function (float $side): bool {
            $word = $this->findWordBehindTheGapAt($side);

            return $this->measureDistanceToTheGapBefore($word, $side) > max(self::MIN_TOLERANCE_IN_PIXELS, $this->measureGapBefore($word));
        });
    }

    /**
     * The gap between two words that lies nearest to the side, or the one before or behind the whole text: a side that the
     * text only sticks out over, or the blanks around it, parts nothing.
     *
     * @return int the index of the word behind the gap; the number of the words for the end of the text
     */
    private function findWordBehindTheGapAt(float $side): int
    {
        $wordBehind = 0;
        $smallestDistance = INF;

        for ($word = 0; $word <= count($this->words); ++$word) {
            $distance = $this->measureDistanceToTheGapBefore($word, $side);

            if ($distance < $smallestDistance) {
                [$wordBehind, $smallestDistance] = [$word, $distance];
            }
        }

        return $wordBehind;
    }

    private function measureDistanceToTheGapBefore(int $word, float $side): float
    {
        $endBefore = $this->words[$word - 1]['right'] ?? -INF;
        $startBehind = $this->words[$word]['left'] ?? INF;

        return max(0.0, $endBefore - $side, $side - $startBehind);
    }

    /**
     * The width of the gap; before and behind the whole text that of the gap nearest to it.
     */
    private function measureGapBefore(int $word): float
    {
        $wordBehindAGap = max(1, min(count($this->words) - 1, $word));

        return $this->words[$wordBehindAGap]['left'] - $this->words[$wordBehindAGap - 1]['right'];
    }

    private function buildRun(int $firstWord, int $lastWord): LayoutRun
    {
        [$first, $last] = [$this->words[$firstWord], $this->words[$lastWord]];
        $length = $last['start'] + $last['length'] - $first['start'];
        $parts = $this->run->parts === [] ? [] : EmphasisPart::cutOut($this->run->parts, $first['start'], $length);

        return new LayoutRun(
            mb_substr($this->run->text, $first['start'], $length),
            $first['left'],
            $last['right'],
            $parts === [] ? $this->run->bold : array_all($parts, static fn(EmphasisPart $part): bool => $part->bold),
            $parts === [] ? $this->run->italic : array_all($parts, static fn(EmphasisPart $part): bool => $part->italic),
            $this->run->isMarginReference,
            EmphasisPart::mergedIfStyled($parts),
            $this->run->fontSize,
            // Of a cut run only the raised number at its start is still known: the start of a paragraph.
            $first['piece']->isRaisedNumber ? [$first['piece']] : [],
        );
    }
}
