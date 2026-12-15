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
            static fn(InlineToken $token): InlineToken => $token->kind === InlineTokenKind::PlainText ? InlineToken::plain(str_replace(["\r\n", "\r"], "\n", $token->text)) : $token,
            InlineTokens::of($text, $spans),
        );
        $markdown = '';

        foreach ($tokens as $position => $token) {
            $markdown .= match ($token->kind) {
                InlineTokenKind::PlainText => $this->formatPlainText($token, $tokens[$position - 1] ?? null, $tokens[$position + 1] ?? null),
                InlineTokenKind::FootnoteReference => $this->formatFootnoteReference((int) $token->footnoteNumber),
                InlineTokenKind::Link => '[' . MarkdownText::escape($token->text) . '](<' . MarkdownText::encodeLinkTarget((string) $token->target) . '>)',
            };
        }

        return MarkdownText::protectLineStarts($markdown);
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
