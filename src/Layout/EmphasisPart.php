<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A piece of the text of a run with its own style: the run "Das neue" whose first word is bold has the parts "Das "
 * (bold) and "neue" (not bold). The texts of the parts of a run write its text.
 *
 * @internal Helper of the table stages, not part of the public API.
 */
final readonly class EmphasisPart
{
    public function __construct(
        public string $text,
        public bool $bold = false,
        public bool $italic = false,
    ) {}

    /**
     * The parts of a run, neighbours of equal style merged; none when the whole run has one style (its flags say it).
     *
     * @param list<self> $parts
     *
     * @return list<self>
     */
    public static function mergedIfStyled(array $parts): array
    {
        $merged = [];

        foreach ($parts as $part) {
            $last = array_key_last($merged);

            if ($last !== null && $merged[$last]->bold === $part->bold && $merged[$last]->italic === $part->italic) {
                $merged[$last] = new self($merged[$last]->text . $part->text, $part->bold, $part->italic);
                continue;
            }

            $merged[] = $part;
        }

        return count($merged) > 1 ? $merged : [];
    }

    /**
     * The parts of a run or segment for putting runs together: its own, or one part with the style of the run.
     *
     * @return non-empty-list<self>
     */
    public static function partsOf(LayoutRun $run): array
    {
        return $run->parts === [] ? [new self($run->text, $run->bold, $run->italic)] : $run->parts;
    }

    /**
     * The parts of two runs put together with the text between them (what the joined text has beyond the two texts).
     * Null when the joined text is not the two texts with a separator in between (a hyphen or a space dropped, other
     * changes); then the style of the pieces is no longer known.
     *
     * @param non-empty-list<self> $first
     * @param non-empty-list<self> $second
     *
     * @return ?list<self> merged, empty when the style is one
     */
    public static function joined(array $first, array $second, string $joinedText): ?array
    {
        $a = implode('', array_map(static fn(self $part): string => $part->text, $first));
        $b = implode('', array_map(static fn(self $part): string => $part->text, $second));

        if ($joinedText === $a . $b) {
            return self::mergedIfStyled([...$first, ...$second]);
        }

        if ($joinedText === $a . ' ' . $b) {
            $before = end($first);
            $after = reset($second);
            $space = $before->bold === $after->bold && $before->italic === $after->italic ? new self(' ', $before->bold, $before->italic) : new self(' ');

            return self::mergedIfStyled([...$first, $space, ...$second]);
        }

        if (str_ends_with($a, '-') && $joinedText === substr($a, 0, -1) . $b) {
            $last = array_pop($first);

            return self::mergedIfStyled(array_values(array_filter(
                [...$first, new self(substr($last->text, 0, -1), $last->bold, $last->italic), ...$second],
                static fn(self $part): bool => $part->text !== '',
            )));
        }

        return null;
    }

    /**
     * The parts of a piece of the text that the parts write.
     *
     * @param list<self> $parts
     * @param int        $start  in characters, from 0
     *
     * @return list<self>
     */
    public static function cutOut(array $parts, int $start, int $length): array
    {
        $cut = [];
        $position = 0;

        foreach ($parts as $part) {
            $from = max(0, $start - $position);
            $until = $start + $length - $position;
            $text = $until > $from ? mb_substr($part->text, $from, $until - $from) : '';
            $position += mb_strlen($part->text);

            if ($text !== '') {
                $cut[] = new self($text, $part->bold, $part->italic);
            }
        }

        return $cut;
    }
}
