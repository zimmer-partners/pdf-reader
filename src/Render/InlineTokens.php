<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\PageMarks;

/**
 * Turns the plain text of a block and its spans back into the pieces that the formatters write: plain text between
 * the spans, links with the text that is shown and footnote references. Spans of a kind that the renderers do not
 * write yet are ignored; their text stays part of the plain text around them.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class InlineTokens
{
    /**
     * @param list<InlineSpan> $spans in text order, not overlapping
     *
     * @return list<InlineToken>
     */
    public static function of(string $text, array $spans): array
    {
        if ($spans === []) {
            return $text === '' ? [] : [InlineToken::plain($text)];
        }

        // Offsets count characters; a text of single-byte characters is cut by bytes, any other by an array of characters.
        $characters = strlen($text) === mb_strlen($text) ? null : (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: null);
        $cut = static fn(int $from, int $to): string => $characters === null
            ? substr($text, $from, $to - $from)
            : implode('', array_slice($characters, $from, $to - $from));
        $tokens = [];
        $position = 0;

        foreach ($spans as $span) {
            if ($span->kind === InlineSpanKind::Footnote) {
                self::addGap($tokens, $cut, $position, $span->start);
                $tokens[] = InlineToken::footnote((int) $span->target);
                $position = $span->end;
            } elseif ($span->kind === InlineSpanKind::Page) {
                self::addGap($tokens, $cut, $position, $span->start);
                $tokens[] = InlineToken::link('#' . PageMarks::anchorOf((string) $span->target), $cut($span->start, $span->end));
                $position = $span->end;
            } elseif ($span->kind->isLink()) {
                self::addGap($tokens, $cut, $position, $span->start);
                $tokens[] = InlineToken::link((string) $span->target, $cut($span->start, $span->end));
                $position = $span->end;
            }
        }

        self::addGap($tokens, $cut, $position, $characters === null ? strlen($text) : count($characters));

        return $tokens;
    }

    /**
     * @param list<InlineToken>            $tokens the tokens so far, by reference (a copy per gap would cost quadratic time)
     * @param callable(int, int): string   $cut
     */
    private static function addGap(array &$tokens, callable $cut, int $from, int $to): void
    {
        if ($to > $from) {
            $tokens[] = InlineToken::plain($cut($from, $to));
        }
    }
}
