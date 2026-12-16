<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\InlineSpan;

/**
 * Turns the plain text of a block into a line of Markdown: footnote markers of known footnotes become `[^n]`, addresses
 * and references (spans) become inline links, everything else is escaped (MarkdownText).
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final readonly class MarkdownInlineFormatter
{
    /**
     * @param array<int, true> $footnoteNumbers the numbers of the footnotes that the document has (as keys)
     */
    public function __construct(
        private array $footnoteNumbers,
    ) {}

    /**
     * @param list<InlineSpan> $spans
     */
    public function format(string $text, array $spans): string
    {
        $tokens = array_map(
            static fn(InlineToken $token): InlineToken => $token->kind === InlineTokenKind::PlainText ? InlineToken::plain(str_replace(["\r\n", "\r"], "\n", $token->text))->inStyle($token->bold, $token->italic) : $token,
            InlineTokens::of($text, $spans),
        );
        /** @var list<array{string, ?InlineToken}> $groups neighbouring pieces of one style, written; a footnote marker is a group of its own without style */
        $groups = [];

        foreach ($tokens as $position => $token) {
            $written = match ($token->kind) {
                InlineTokenKind::PlainText => $this->formatPlainText($token, $tokens[$position - 1] ?? null, $tokens[$position + 1] ?? null),
                InlineTokenKind::FootnoteReference => $this->formatFootnoteReference((int) $token->footnoteNumber),
                InlineTokenKind::Link => '[' . MarkdownText::escape($token->text) . '](<' . MarkdownText::encodeLinkTarget((string) $token->target) . '>)',
            };
            $last = array_key_last($groups);

            if ($token->kind !== InlineTokenKind::FootnoteReference && $last !== null && $groups[$last][1] !== null && $token->hasSameStyleAs($groups[$last][1])) {
                $groups[$last][0] .= $written;
                continue;
            }

            $groups[] = [$written, $token->kind === InlineTokenKind::FootnoteReference ? null : $token];
        }

        $markdown = '';

        foreach ($groups as $position => [$written, $style]) {
            $markdown .= $style !== null && $style->hasStyle() ? $this->withEmphasis($written, $style, $markdown, $groups[$position + 1][0] ?? '') : $written;
        }

        return MarkdownText::protectLineStarts($markdown);
    }

    /**
     * Neighbouring pieces of one style are written between one pair of marks; white space at the edges of the group
     * stays outside the marks (`**b **c` would not be emphasis), a group of nothing but white space has no marks. Where
     * CommonMark would not read the marks as emphasis (`Kosten*(netto)*`: punctuation at the edge, a letter outside) the
     * group is written in HTML tags, which GFM allows inline.
     */
    private function withEmphasis(string $markdown, InlineToken $style, string $before, string $following): string
    {
        preg_match('/^([\s\p{Z}]*)(.*?)([\s\p{Z}]*)$/su', $markdown, $parts);
        [, $leading, $inner, $trailing] = $parts + [1 => '', 2 => $markdown, 3 => ''];

        if ($inner === '') {
            return $markdown;
        }

        $previous = $leading !== '' ? mb_substr($leading, -1) : mb_substr($before, -1);
        $next = $trailing !== '' ? mb_substr($trailing, 0, 1) : mb_substr($following, 0, 1);

        if ($this->canOpen(mb_substr($inner, 0, 1), $previous) && $this->canClose(mb_substr($inner, -1), $next)) {
            $marks = $style->bold && $style->italic ? '***' : ($style->bold ? '**' : '*');

            return $leading . $marks . $inner . $marks . $trailing;
        }

        $html = $style->italic ? '<em>' . $inner . '</em>' : $inner;

        return $leading . ($style->bold ? '<strong>' . $html . '</strong>' : $html) . $trailing;
    }

    /** A left-flanking run of marks: no white space after it, and punctuation after it only where white space or punctuation is before it. */
    private function canOpen(string $first, string $previous): bool
    {
        return !$this->isWhiteSpace($first) && (!$this->isPunctuation($first) || $previous === '' || $this->isWhiteSpace($previous) || $this->isPunctuation($previous));
    }

    /** A right-flanking run of marks: no white space before it, and punctuation before it only where white space or punctuation follows. */
    private function canClose(string $last, string $next): bool
    {
        return !$this->isWhiteSpace($last) && (!$this->isPunctuation($last) || $next === '' || $this->isWhiteSpace($next) || $this->isPunctuation($next));
    }

    private function isWhiteSpace(string $character): bool
    {
        return preg_match('/^[\s\p{Z}]$/u', $character) === 1;
    }

    private function isPunctuation(string $character): bool
    {
        return preg_match('/^[\p{P}\p{S}]$/u', $character) === 1;
    }

    /**
     * Plain text between two other pieces: an exclamation mark before a link or a reference would make an image, and a
     * colon right after a reference would make the line a footnote definition, so both are escaped.
     */
    private function formatPlainText(InlineToken $token, ?InlineToken $previousToken, ?InlineToken $nextToken): string
    {
        $markdown = MarkdownText::escape($token->text);

        if ($nextToken !== null && $nextToken->kind !== InlineTokenKind::PlainText && str_ends_with($markdown, '!')) {
            $markdown = substr($markdown, 0, -1) . '\\!';
        }

        if ($previousToken !== null && $this->isWrittenAsFootnoteReference($previousToken) && str_starts_with($markdown, ':')) {
            $markdown = '\\' . $markdown;
        }

        return $markdown;
    }

    private function isWrittenAsFootnoteReference(InlineToken $token): bool
    {
        return $token->kind === InlineTokenKind::FootnoteReference && isset($this->footnoteNumbers[(int) $token->footnoteNumber]);
    }

    private function formatFootnoteReference(int $footnoteNumber): string
    {
        return isset($this->footnoteNumbers[$footnoteNumber]) ? '[^' . $footnoteNumber . ']' : (string) $footnoteNumber;
    }
}
