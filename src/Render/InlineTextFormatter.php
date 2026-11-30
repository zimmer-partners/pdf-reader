<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Turns the plain text of a block into HTML: LinkDetector finds the pieces (footnote markers, web addresses, e-mail
 * addresses, DOI references and, with a reference linker, document numbers) and this class writes them as HTML:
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

    private readonly LinkDetector $linkDetector;

    /**
     * @param array<int, string> $footnoteLabels number of the footnote in the document => number as printed
     */
    public function __construct(
        private readonly string $classPrefix,
        ?ReferenceLinker $referenceLinker = null,
        private readonly array $footnoteLabels = [],
    ) {
        // The detector refuses a reference pattern that does not compile, so a broken one fails here.
        $this->linkDetector = new LinkDetector($referenceLinker);
    }

    public function format(string $text): string
    {
        $html = '';

        foreach ($this->linkDetector->splitIntoTokens($text) as $token) {
            $html .= match ($token->kind) {
                InlineTokenKind::PlainText => Html::escape($token->text),
                InlineTokenKind::FootnoteReference => $this->renderFootnoteReference((int) $token->footnoteNumber),
                InlineTokenKind::Link => $this->link((string) $token->target, $token->text),
            };
        }

        return $html;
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
        return '<sup><a class="' . $this->classPrefix . 'fn-ref"' . $anchor . ' href="#fn-' . $number . '" aria-label="Fussnote ' . $label . '">' . $label . '</a></sup>';
    }

    private function link(string $target, string $text): string
    {
        return '<a href="' . Html::escape($target) . '">' . Html::escape($text) . '</a>';
    }
}
