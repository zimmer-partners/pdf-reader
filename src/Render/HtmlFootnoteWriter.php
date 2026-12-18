<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;

/**
 * Writes the footnotes of a document as a section at the end of the text.
 *
 * @internal Helper of the HTML renderer, not part of the public API.
 */
final readonly class HtmlFootnoteWriter
{
    public function __construct(
        private string $classPrefix,
        private Labels $labels,
    ) {}

    /**
     * All footnotes at the end of the text: where a marker leads without JavaScript, what print and copy see. The back
     * link appears only when a marker in the text points to the footnote.
     *
     * @param list<TextBlock> $footnotes
     */
    public function buildFootnoteSection(array $footnotes, InlineTextFormatter $formatter): string
    {
        if ($footnotes === []) {
            return '';
        }

        $items = '';
        foreach ($footnotes as $footnote) {
            $number = (int) $footnote->number;
            $backLink = $formatter->hasReferenced($number)
                ? ' <a class="' . $this->classPrefix . 'fn-back" href="#fnref-' . $number . '" aria-label="' . Html::escape($this->labels->backToText) . '">↩</a>'
                : '';

            // The space inside the number keeps "1 Marti" apart when the text is copied or read aloud; the layout ignores it.
            $items .= '<li id="fn-' . $number . '"><span class="' . $this->classPrefix . 'fn-number">' . Html::escape((string) $footnote->marker) . ' </span>'
                . '<span class="' . $this->classPrefix . 'fn-text">' . $formatter->format($footnote->text, $footnote->spans) . $backLink . '</span></li>';
        }

        return '<section class="' . $this->classPrefix . 'footnotes" aria-labelledby="footnotes-title"><h2 id="footnotes-title">' . Html::escape($this->labels->footnotes) . '</h2>'
            . '<ol class="' . $this->classPrefix . 'footnote-list" role="list">' . $items . '</ol></section>';
    }
}
