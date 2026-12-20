<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * A line of a table of contents in the PDF: the title, a row of dots and the page number. A long title can leave room
 * for two dots only (25.0711.01, chapter 6), so two dots are enough.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DotLeaderLine
{
    private const LEADER_AND_PAGE_PATTERN = '/\s*\.{2,}\s*(?<page>\d{1,4})\s*$/u';

    public static function isEntry(string $text): bool
    {
        return preg_match(self::LEADER_AND_PAGE_PATTERN, $text) === 1;
    }

    public static function withoutLeaderAndPage(string $text): string
    {
        return trim((string) preg_replace(self::LEADER_AND_PAGE_PATTERN, '', $text));
    }

    /**
     * The page number behind the leader, null for a line that is no entry.
     */
    public static function pageNumberOf(string $text): ?string
    {
        return preg_match(self::LEADER_AND_PAGE_PATTERN, $text, $match) === 1 ? $match['page'] : null;
    }
}
