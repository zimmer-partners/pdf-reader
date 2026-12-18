<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\SymbolFontCharacters;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;

/**
 * Turns the parts of the text of a cell that are bold or italic into spans, in characters of the cell text (it still
 * holds the footnote marker placeholders, InlineSpanBuilder maps the offsets to the plain text).
 *
 * A part without a letter or digit (a bullet, a space, punctuation) takes the style of its neighbours inside a styled
 * range and is never the edge of one. A cell that is bold or italic as a whole has no span of that kind, its flag says
 * it. An italic range that partly overlaps a bold one is cut at the bold edges, so spans of the two kinds nest or
 * stand apart.
 *
 * @internal Helper of the table builder, not part of the public API.
 */
final class CellEmphasis
{
    private const string PLACEHOLDER_PATTERN = '/\x{E000}\d+\x{E001}/u';

    /**
     * @return list<InlineSpan> by start, the longer first; for the text of the segment without symbol font characters
     */
    public static function spansOf(LayoutRun $segment): array
    {
        if ($segment->parts === []) {
            return [];
        }

        $spans = [];
        $position = 0;
        /** @var list<array{int, int, bool, bool, bool}> $pieces start, end, bold, italic, is a part with letters or digits */
        $pieces = [];

        foreach ($segment->parts as $part) {
            $end = $position + mb_strlen($part->text);
            $pieces[] = [$position, $end, $part->bold, $part->italic, self::hasLetterOrDigit($part)];
            $position = $end;
        }

        $boldRanges = $segment->bold ? [] : self::rangesOf($pieces, 2);
        $italicRanges = $segment->italic ? [] : self::rangesOf($pieces, 3);

        foreach ($boldRanges as [$start, $end]) {
            $spans[] = [$start, $end, InlineSpanKind::Bold];
        }

        foreach (self::cutAtTheEdgesOfPartialOverlaps($italicRanges, $boldRanges) as [$start, $end]) {
            $spans[] = [$start, $end, InlineSpanKind::Italic];
        }

        $spans = self::withoutSymbolFontCharacters($segment->text, $spans);
        usort($spans, static fn(array $first, array $second): int => [$first[0], $second[1]] <=> [$second[0], $first[1]]);

        return array_map(static fn(array $span): InlineSpan => new InlineSpan($span[0], $span[1], $span[2]), $spans);
    }

    private static function hasLetterOrDigit(EmphasisPart $part): bool
    {
        return preg_match('/[\p{L}\p{N}]/u', (string) preg_replace(self::PLACEHOLDER_PATTERN, '', $part->text)) === 1;
    }

    /**
     * The ranges of the pieces that are bold (column 2) or italic (column 3): from the first to the last piece with
     * letters or digits in the style, over the pieces without between them.
     *
     * @param list<array{int, int, bool, bool, bool}> $pieces
     *
     * @return list<array{int, int}>
     */
    private static function rangesOf(array $pieces, int $styleColumn): array
    {
        $ranges = [];
        $open = null;

        foreach ($pieces as $piece) {
            if (!$piece[4]) {
                continue;
            }

            if ($piece[$styleColumn]) {
                $open = [$open[0] ?? $piece[0], $piece[1]];
                continue;
            }

            if ($open !== null) {
                $ranges[] = $open;
                $open = null;
            }
        }

        if ($open !== null) {
            $ranges[] = $open;
        }

        return $ranges;
    }

    /**
     * @param list<array{int, int}> $ranges
     * @param list<array{int, int}> $others
     *
     * @return list<array{int, int}>
     */
    private static function cutAtTheEdgesOfPartialOverlaps(array $ranges, array $others): array
    {
        $cut = [];

        foreach ($ranges as [$start, $end]) {
            $points = [];

            foreach ($others as [$otherStart, $otherEnd]) {
                $overlaps = $otherStart < $end && $otherEnd > $start;
                $nested = ($otherStart <= $start && $otherEnd >= $end) || ($start <= $otherStart && $end >= $otherEnd);

                if (!$overlaps || $nested) {
                    continue;
                }

                foreach ([$otherStart, $otherEnd] as $point) {
                    if ($point > $start && $point < $end) {
                        $points[] = $point;
                    }
                }
            }

            $points = array_values(array_unique($points));
            sort($points);
            $from = $start;

            foreach ([...$points, $end] as $point) {
                $cut[] = [$from, $point];
                $from = $point;
            }
        }

        return $cut;
    }

    /**
     * The offsets for the text that TableCell keeps: the characters of the symbol font are removed from it.
     *
     * @param list<array{int, int, InlineSpanKind}> $spans
     *
     * @return list<array{int, int, InlineSpanKind}>
     */
    private static function withoutSymbolFontCharacters(string $text, array $spans): array
    {
        if (SymbolFontCharacters::removeFromText($text) === $text) {
            return $spans;
        }

        $mapped = [];
        $length = mb_strlen(SymbolFontCharacters::removeFromText($text));

        foreach ($spans as [$start, $end, $kind]) {
            $newStart = min($length, mb_strlen(SymbolFontCharacters::removeFromText(mb_substr($text, 0, $start))));
            $newEnd = min($length, mb_strlen(SymbolFontCharacters::removeFromText(mb_substr($text, 0, $end))));

            if ($newEnd > $newStart) {
                $mapped[] = [$newStart, $newEnd, $kind];
            }
        }

        return $mapped;
    }
}
