<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\PageMarks;

/**
 * Turns the plain text of a block and its spans back into the pieces that the formatters write: plain text between
 * the spans, links with the text that is shown and footnote references. Bold and italic spans give the pieces
 * of plain text and links their style; spans of a kind that the renderers do not know are ignored, their text stays part
 * of the plain text around them.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class InlineTokens
{
    /**
     * @param list<InlineSpan> $spans by start, the longer first; emphasis spans may contain the others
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
        /** @var list<array{InlineToken, int, int}> $placed the tokens with the range of the text they show */
        $placed = [];
        $emphasis = [];
        $position = 0;

        foreach ($spans as $span) {
            if ($span->kind->isEmphasis()) {
                $emphasis[] = $span;
            } elseif ($span->kind === InlineSpanKind::Footnote) {
                self::addGap($placed, $cut, $position, $span->start);
                $placed[] = [InlineToken::footnote((int) $span->target), $span->start, $span->start];
                $position = $span->end;
            } elseif ($span->kind === InlineSpanKind::Page) {
                self::addGap($placed, $cut, $position, $span->start);
                $placed[] = [InlineToken::link('#' . PageMarks::anchorOf((string) $span->target), $cut($span->start, $span->end)), $span->start, $span->end];
                $position = $span->end;
            } elseif ($span->kind->isLink()) {
                self::addGap($placed, $cut, $position, $span->start);
                $placed[] = [InlineToken::link((string) $span->target, $cut($span->start, $span->end)), $span->start, $span->end];
                $position = $span->end;
            }
        }

        self::addGap($placed, $cut, $position, $characters === null ? strlen($text) : count($characters));

        return $emphasis === [] ? array_column($placed, 0) : self::withEmphasis($placed, $emphasis, $cut);
    }

    /**
     * Cuts the plain text and the links at every edge of an emphasis span and gives each piece its style.
     *
     * @param list<array{InlineToken, int, int}> $placed
     * @param list<InlineSpan>                   $emphasis
     * @param callable(int, int): string         $cut
     *
     * @return list<InlineToken>
     */
    private static function withEmphasis(array $placed, array $emphasis, callable $cut): array
    {
        $edges = [];

        foreach ($emphasis as $span) {
            $edges[$span->start] = $span->start;
            $edges[$span->end] = $span->end;
        }
        sort($edges);

        $tokens = [];

        foreach ($placed as [$token, $start, $end]) {
            if ($token->kind === InlineTokenKind::FootnoteReference) {
                $tokens[] = $token;
                continue;
            }

            $from = $start;

            foreach ([...array_filter($edges, static fn(int $edge): bool => $edge > $start && $edge < $end), $end] as $to) {
                $bold = self::isCovered($emphasis, InlineSpanKind::Bold, $from, $to);
                $italic = self::isCovered($emphasis, InlineSpanKind::Italic, $from, $to);
                $piece = $token->kind === InlineTokenKind::Link ? InlineToken::link((string) $token->target, $cut($from, $to)) : InlineToken::plain($cut($from, $to));
                $tokens[] = $piece->inStyle($bold, $italic);
                $from = $to;
            }
        }

        return $tokens;
    }

    /**
     * @param list<InlineSpan> $emphasis
     */
    private static function isCovered(array $emphasis, InlineSpanKind $kind, int $from, int $to): bool
    {
        return array_any($emphasis, static fn(InlineSpan $span): bool => $span->kind === $kind && $span->start <= $from && $span->end >= $to);
    }

    /**
     * @param list<array{InlineToken, int, int}> $placed the tokens so far, by reference (a copy per gap would cost quadratic time)
     * @param callable(int, int): string         $cut
     */
    private static function addGap(array &$placed, callable $cut, int $from, int $to): void
    {
        if ($to > $from) {
            $placed[] = [InlineToken::plain($cut($from, $to)), $from, $to];
        }
    }
}
