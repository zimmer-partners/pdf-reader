<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\InlineSpan;

/**
 * Turns the plain text of a block and its spans into text without any markup: a link is its text only, bold and italic
 * are dropped, a footnote marker of a footnote that the document has is `[label]` (the label as printed), the marker of
 * a footnote that is missing is its plain number.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final readonly class PlainTextInline
{
    /**
     * @param array<int, string> $footnoteLabels number of the footnote in the document => label as printed
     */
    public function __construct(private array $footnoteLabels) {}

    /**
     * @param list<InlineSpan> $spans
     */
    public function format(string $text, array $spans): string
    {
        $plain = '';

        foreach (InlineTokens::of($text, $spans) as $token) {
            $plain .= match ($token->kind) {
                InlineTokenKind::PlainText, InlineTokenKind::Link => $token->text,
                InlineTokenKind::FootnoteReference => $this->writeFootnoteReference((int) $token->footnoteNumber),
            };
        }

        return str_replace(["\r\n", "\r"], "\n", $plain);
    }

    private function writeFootnoteReference(int $footnoteNumber): string
    {
        return isset($this->footnoteLabels[$footnoteNumber]) ? '[' . $this->footnoteLabels[$footnoteNumber] . ']' : (string) $footnoteNumber;
    }
}
