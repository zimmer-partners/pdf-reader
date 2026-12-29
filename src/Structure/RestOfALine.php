<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * What is left of a line when a stage has taken some of its runs: a line of the other runs, with the style (size and
 * weight) of their characters. Top and height are those of the old line (the runs do not keep them).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class RestOfALine
{
    /**
     * @param non-empty-list<LayoutRun> $keptRuns from left to right
     */
    public static function of(LayoutLine $line, array $keptRuns): LayoutLine
    {
        [$fontSize, $isBold] = self::findDominantStyle($keptRuns, $line);
        $text = implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $keptRuns));

        return new LayoutLine($text, $fontSize, $isBold, $line->top, $keptRuns[0]->left, $keptRuns[count($keptRuns) - 1]->right, $line->height, $keptRuns);
    }

    /**
     * The style that most characters of the runs have, like the layout reader measures it for a whole line; the style of the
     * old line wins a tie (the line is not restyled where the taken runs decide nothing). A run without a known size has the
     * size of the old line.
     *
     * @param non-empty-list<LayoutRun> $runs
     *
     * @return array{0: float, 1: bool} font size and weight
     */
    private static function findDominantStyle(array $runs, LayoutLine $line): array
    {
        $characters = [];
        $styles = [];

        foreach ($runs as $run) {
            $fontSize = $run->fontSize > 0.0 ? $run->fontSize : $line->fontSize;
            $key = $fontSize . '|' . ($run->bold ? 1 : 0);
            $characters[$key] = ($characters[$key] ?? 0) + mb_strlen($run->text);
            $styles[$key] = [$fontSize, $run->bold];
        }

        $ownKey = $line->fontSize . '|' . ($line->bold ? 1 : 0);
        $most = max($characters);

        if (($characters[$ownKey] ?? 0) === $most) {
            return [$line->fontSize, $line->bold];
        }

        return $styles[(string) array_search($most, $characters, true)];
    }
}
