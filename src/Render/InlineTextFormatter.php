<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\InlineSpan;

/**
 * Turns the plain text of a block and its spans into HTML (footnotes, web addresses, e-mail addresses, DOI and project
 * references, bold and italic parts of a cell; InlineTokens cuts the text into pieces) and this class writes them as HTML:
 * footnote markers become raised links to their footnote, addresses become links. Every piece is escaped, so nothing of
 * the text reaches the page unescaped and links never nest.
 *
 * One formatter serves one page: the first marker of a footnote gets the anchor that the footnote links back to.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class InlineTextFormatter
{
    /** @var array<int, true> */
    private array $referencedFootnotes = [];

    /**
     * @param array<int, string> $footnoteLabels number of the footnote in the document => number as printed
     */
    public function __construct(
        private readonly string $classPrefix,
        private readonly array $footnoteLabels = [],
        private readonly Labels $labels = new Labels(),
    ) {}

    /**
     * @param list<InlineSpan> $spans
     */
    public function format(string $text, array $spans): string
    {
        $html = '';
        $group = '';
        $groupToken = null;

        foreach (InlineTokens::of($text, $spans) as $token) {
            if ($groupToken !== null && !$token->hasSameStyleAs($groupToken)) {
                $html .= $this->withEmphasis($group, $groupToken);
                $group = '';
                $groupToken = null;
            }

            $written = match ($token->kind) {
                InlineTokenKind::PlainText => Html::escape($token->text),
                InlineTokenKind::FootnoteReference => $this->renderFootnoteReference((int) $token->footnoteNumber),
                InlineTokenKind::Link => $this->link((string) $token->target, $token->text),
            };

            // A footnote marker is written outside emphasis; it ends the group of its neighbours.
            if ($token->kind === InlineTokenKind::FootnoteReference) {
                $html .= $this->withEmphasis($group, $groupToken) . $written;
                $group = '';
                $groupToken = null;
                continue;
            }

            $group .= $written;
            $groupToken = $token;
        }

        return $html . $this->withEmphasis($group, $groupToken);
    }

    /**
     * Neighbouring pieces of one style are written in one tag, bold outside italic.
     */
    private function withEmphasis(string $html, ?InlineToken $style): string
    {
        if ($style === null || $html === '') {
            return $html;
        }

        $html = $style->italic ? '<em>' . $html . '</em>' : $html;

        return $style->bold ? '<strong>' . $html . '</strong>' : $html;
    }

    public function hasReferenced(int $footnoteNumber): bool
    {
        return isset($this->referencedFootnotes[$footnoteNumber]);
    }

    private function renderFootnoteReference(int $number): string
    {
        if (!isset($this->footnoteLabels[$number])) {
            return Html::escape((string) $number);
        }

        // Only the first marker carries the anchor, so that ids stay unique when a footnote is referenced twice.
        $anchor = $this->hasReferenced($number) ? '' : ' id="fnref-' . $number . '"';
        $this->referencedFootnotes[$number] = true;

        $label = Html::escape($this->footnoteLabels[$number]);

        // A screen reader says "Fussnote 1" instead of a lone "1" in the middle of the sentence.
        return '<sup><a class="' . $this->classPrefix . 'fn-ref"' . $anchor . ' href="#fn-' . $number . '" aria-label="' . Html::escape($this->labels->nameFootnoteReference($this->footnoteLabels[$number])) . '">' . $label . '</a></sup>';
    }

    private function link(string $target, string $text): string
    {
        return '<a href="' . Html::escape($target) . '">' . Html::escape($text) . '</a>';
    }
}
