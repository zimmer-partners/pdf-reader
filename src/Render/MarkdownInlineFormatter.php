<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Turns the plain text of a block into a line of Markdown: footnote markers of known footnotes become `[^n]`, addresses
 * and references become inline links, everything else is escaped (MarkdownText).
 */
final readonly class MarkdownInlineFormatter
{
    /**
     * @param array<int, true> $footnoteNumbers the numbers of the footnotes that the document has (as keys)
     */
    public function __construct(
        private LinkDetector $linkDetector,
        private array $footnoteNumbers,
    ) {}

    public function format(string $text): string
    {
        $markdown = '';

        foreach ($this->linkDetector->splitIntoTokens($text) as $token) {
            $markdown .= match ($token->kind) {
                InlineTokenKind::PlainText => MarkdownText::escape($token->text),
                InlineTokenKind::FootnoteReference => $this->formatFootnoteReference((int) $token->footnoteNumber),
                InlineTokenKind::Link => '[' . MarkdownText::escape($token->text) . '](<' . MarkdownText::encodeLinkTarget((string) $token->target) . '>)',
            };
        }

        return MarkdownText::protectLineStarts($markdown);
    }

    private function formatFootnoteReference(int $footnoteNumber): string
    {
        return isset($this->footnoteNumbers[$footnoteNumber]) ? '[^' . $footnoteNumber . ']' : (string) $footnoteNumber;
    }
}
